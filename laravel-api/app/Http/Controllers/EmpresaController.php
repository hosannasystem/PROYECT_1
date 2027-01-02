<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\CondicionPago;
use App\Models\Empresa;
use App\Models\FaseProyecto;
use App\Models\FlujoAprobacion;
use App\Models\GrupoMaterial;
use App\Models\Moneda;
use App\Models\RrhhCargo;
use App\Models\RrhhCategoria;
use App\Models\RrhhIndicador;
use App\Models\RrhhLeyendaEstado;
use App\Models\RrhhLeyendaRooster;
use App\Models\RrhhLeyendaTareo;
use App\Models\RrhhRooster;
use App\Models\RubroProveedor;
use App\Models\TipoCompra;
use App\Models\TipoComprobante;
use App\Models\TipoOrden;
use App\Models\TipoRequerimiento;
use App\Models\UnidadMedida;
use App\Models\User;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Empresas del sistema. Solo el Super Admin llega acá (permiso
 * empresas.administrar, exclusivo suyo). Las empresas no se borran:
 * se activan/desactivan.
 */
class EmpresaController extends Controller
{
    private const RELACIONES = ['distrito.provincia.departamento', 'gerente:id,empresa_id,name,email,activo,debe_cambiar_password,created_at'];

    public function index()
    {
        return response()->json([
            'data' => Empresa::with(self::RELACIONES)->orderBy('razon_social')->get(),
        ]);
    }

    public function show(Empresa $empresa)
    {
        return response()->json(['data' => $empresa->load(self::RELACIONES)]);
    }

    /**
     * Crea la empresa y su gerente de una sola vez: si algo falla no queda
     * ni la empresa ni el gerente. La contraseña temporal del gerente se
     * devuelve solo en esta respuesta (después queda cifrada).
     */
    public function store(Request $request)
    {
        // Una sola validación, para que el formulario muestre todos los errores juntos.
        $data = $this->validarEmpresa($request, null, [
            'gerente_nombre' => ['required', 'string', 'max:100'],
            'gerente_correo' => ['required', 'email', 'max:150', 'unique:users,email'],
            'logo' => $this->reglasLogo(),
        ]);

        $logoPath = $request->hasFile('logo') ? $this->guardarLogo($request->file('logo')) : null;

        try {
            [$empresa, $gerente, $passwordTemporal] = DB::transaction(function () use ($data, $logoPath) {
                $empresa = Empresa::create([
                    ...$this->soloCamposEmpresa($data),
                    'logo_path' => $logoPath,
                    'activo' => true,
                ]);

                [$gerente, $passwordTemporal] = $empresa->crearGerente($data['gerente_nombre'], $data['gerente_correo']);
                Area::crearIniciales($empresa->id);
                TipoOrden::crearIniciales($empresa->id);
                RubroProveedor::crearIniciales($empresa->id);
                TipoComprobante::crearIniciales($empresa->id);
                Moneda::crearIniciales($empresa->id);
                FaseProyecto::crearIniciales($empresa->id);
                TipoRequerimiento::crearIniciales($empresa->id);
                TipoCompra::crearIniciales($empresa->id);
                UnidadMedida::crearIniciales($empresa->id);
                GrupoMaterial::crearIniciales($empresa->id);
                FlujoAprobacion::crearIniciales($empresa->id);
                CondicionPago::crearIniciales($empresa->id);
                RrhhLeyendaTareo::crearIniciales($empresa->id);
                RrhhCategoria::crearIniciales($empresa->id);
                RrhhCargo::crearIniciales($empresa->id);
                RrhhRooster::crearIniciales($empresa->id);
                RrhhLeyendaRooster::crearIniciales($empresa->id);
                RrhhIndicador::crearIniciales($empresa->id);
                RrhhLeyendaEstado::crearIniciales($empresa->id);

                return [$empresa, $gerente, $passwordTemporal];
            });
        } catch (Throwable $e) {
            // La empresa no se guardó: el logo subido quedaría huérfano.
            if ($logoPath) {
                Storage::disk('public')->delete($logoPath);
            }
            throw $e;
        }

        return response()->json([
            'data' => [
                'empresa' => $empresa->load(self::RELACIONES),
                'acceso_gerente' => [
                    'nombre' => $gerente->name,
                    'correo' => $gerente->email,
                    'password_temporal' => $passwordTemporal,
                ],
            ],
        ], 201);
    }

    /** Edita los datos de la empresa. El gerente y el logo tienen su propio camino. */
    public function update(Request $request, Empresa $empresa)
    {
        $data = $this->validarEmpresa($request, $empresa->id);

        $empresa->update($this->soloCamposEmpresa($data));

        return response()->json(['data' => $empresa->load(self::RELACIONES)]);
    }

    /** Sube o reemplaza el logo (va aparte porque los archivos no viajan bien en PUT). */
    public function actualizarLogo(Request $request, Empresa $empresa)
    {
        $request->validate(['logo' => ['required', ...$this->reglasLogo()]]);

        $anterior = $empresa->logo_path;
        $empresa->update(['logo_path' => $this->guardarLogo($request->file('logo'))]);

        if ($anterior) {
            Storage::disk('public')->delete($anterior);
        }

        return response()->json(['data' => $empresa->load(self::RELACIONES)]);
    }

    public function eliminarLogo(Empresa $empresa)
    {
        if ($empresa->logo_path) {
            Storage::disk('public')->delete($empresa->logo_path);
            $empresa->update(['logo_path' => null]);
        }

        return response()->json(['data' => $empresa->load(self::RELACIONES)]);
    }

    /**
     * Activa o desactiva la empresa. Al desactivarla se cierran al instante
     * las sesiones abiertas de toda su gente.
     */
    public function cambiarEstado(Request $request, Empresa $empresa)
    {
        $data = $request->validate(['activo' => ['required', 'boolean']]);

        DB::transaction(function () use ($empresa, $data) {
            $empresa->update(['activo' => $data['activo']]);

            if (! $data['activo']) {
                DB::table('personal_access_tokens')
                    ->where('tokenable_type', (new User)->getMorphClass())
                    ->whereIn('tokenable_id', $empresa->usuarios()->select('id'))
                    ->delete();
            }
        });

        return response()->json(['data' => $empresa->load(self::RELACIONES)]);
    }

    /**
     * Nueva contraseña temporal para el gerente. Igual que al crear la
     * empresa, se devuelve solo en esta respuesta.
     */
    public function restablecerPasswordGerente(Empresa $empresa)
    {
        try {
            [$gerente, $passwordTemporal] = $empresa->restablecerPasswordGerente();
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'data' => [
                'empresa' => $empresa->load(self::RELACIONES),
                'acceso_gerente' => [
                    'nombre' => $gerente->name,
                    'correo' => $gerente->email,
                    'password_temporal' => $passwordTemporal,
                ],
            ],
        ]);
    }

    private function validarEmpresa(Request $request, ?int $ignorarId = null, array $reglasExtra = []): array
    {
        return $request->validate([
            ...$reglasExtra,
            'razon_social' => ['required', 'string', 'max:150'],
            // RUC peruano: 11 dígitos; 10 = persona natural, 20 = persona jurídica
            // (15 y 17 son casos especiales que SUNAT también emite).
            'ruc' => ['required', 'regex:/^(10|15|17|20)\d{9}$/', Rule::unique('empresas', 'ruc')->ignore($ignorarId)],
            'direccion' => ['required', 'string', 'max:200'],
            'distrito_id' => ['required', 'string', 'size:6', 'exists:distritos,id'],
            'correo' => ['required', 'email', 'max:150'],
            'telefono' => ['required', 'regex:/^\d{6,15}$/'],
        ], [
            'ruc.regex' => 'El RUC debe tener 11 dígitos y empezar con 10, 15, 17 o 20.',
            'ruc.unique' => 'Ya existe una empresa con ese RUC.',
            'telefono.regex' => 'El teléfono debe tener solo números (de 6 a 15 dígitos).',
            'distrito_id.exists' => 'El distrito elegido no existe.',
            'gerente_correo.unique' => 'Ese correo ya lo usa otro usuario del sistema.',
        ]);
    }

    private function soloCamposEmpresa(array $data): array
    {
        return array_intersect_key($data, array_flip(['razon_social', 'ruc', 'direccion', 'distrito_id', 'correo', 'telefono']));
    }

    private function reglasLogo(): array
    {
        return ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'];
    }

    private function guardarLogo(UploadedFile $archivo): string
    {
        return $archivo->store('logos', 'public');
    }
}
