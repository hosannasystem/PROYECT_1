<?php

namespace App\Services;

use App\Models\Area;
use App\Models\Chat;
use App\Models\ChatMensaje;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\Proveedor;
use App\Models\Proyecto;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Chats entre áreas, y de Logística con los proveedores.
 *
 * Cada lado es un «punto»: un área en un lugar («a12o3» = área 12 en la obra 3;
 * «a5o0» = área 5 de la oficina central), «logistica» o un proveedor («prov7»).
 * Los adicionales comparten los chats de su proyecto principal.
 *
 * - Un área de proyecto habla con las de su misma obra y con las corporativas.
 * - Un área corporativa habla con las corporativas y con las de todas las obras.
 * - Logística (módulo «logistica») habla además con los proveedores; el
 *   proveedor, solo con Logística.
 * - El mensaje lo ven todos los del área. Cada persona lleva su propia cuenta
 *   de lo que ya leyó.
 * - Los trabajadores de obra (entran con DNI) no tienen chat.
 */
class Chats
{
    public const LOGISTICA = 'logistica';

    public const MAX_TEXTO = 2000;

    private const POR_VEZ = 50;

    // ── Quién ──

    /**
     * Desde dónde escribe esta persona.
     *
     * @return Collection<string, array{clave: string, nombre: string, lugar: string, area_id: ?int, obra_id: ?int, desde: CarbonInterface}>
     */
    public static function puntos(User|CuentaEmpleado|Proveedor $quien): Collection
    {
        if ($quien instanceof Proveedor) {
            return collect([self::puntoProveedor($quien)])->keyBy('clave');
        }
        if ($quien instanceof User) {
            if ($quien->empresa_id === null || ! $quien->esGerente()) {
                return collect();
            }

            return Area::where('empresa_id', $quien->empresa_id)->where('del_sistema', true)->where('nombre', Area::GERENTE_GENERAL)->get()
                ->map(fn ($a) => self::punto($a, null, $quien->created_at))->keyBy('clave');
        }
        $lugares = $quien->empleadosActivos()->with(['area', 'proyecto.padre'])->orderBy('id')->get()->filter(fn (Empleado $e) => $e->area !== null);
        $puntos = $lugares->map(fn (Empleado $e) => self::punto($e->area, $e->proyecto?->padre ?? $e->proyecto, $e->created_at))->unique('clave')->keyBy('clave');
        if ($logistico = $lugares->first(fn (Empleado $e) => $e->area->usaModulo('logistica'))) {
            $puntos[self::LOGISTICA] = self::puntoLogistica($logistico->created_at);
        }

        return $puntos;
    }

    /** Con quién puede hablar (y las conversaciones que ya tiene), lo último primero. */
    public static function contactos(User|CuentaEmpleado|Proveedor $quien, mixed $desde): array
    {
        $yo = self::elegido($quien, $desde);
        $chats = self::chatsDe($quien->empresa_id, $yo)->keyBy(fn (Chat $c) => self::otraClave($c, $yo));
        $ultimos = ChatMensaje::whereIn('id', ChatMensaje::whereIn('chat_id', $chats->pluck('id'))->groupBy('chat_id')->selectRaw('max(id)'))->get()->keyBy('chat_id');
        $sinLeer = self::sinLeerPorChat($quien, $yo);

        $lista = self::destinos($quien->empresa_id, $yo);
        // Con quien ya habló sigue a la vista aunque ahora esté inactivo (solo para leer).
        foreach ($chats->diffKeys($lista) as $clave => $c) {
            if ($p = self::buscar($quien->empresa_id, $clave)) {
                $lista[$clave] = ['puede_escribir' => false] + $p;
            }
        }

        return $lista->map(function (array $p) use ($chats, $ultimos, $sinLeer, $yo) {
            $chat = $chats[$p['clave']] ?? null;
            $m = $chat ? $ultimos[$chat->id] ?? null : null;

            return [
                'clave' => $p['clave'], 'nombre' => $p['nombre'], 'lugar' => $p['lugar'], 'personas' => $p['personas'] ?? null,
                'puede_escribir' => $p['puede_escribir'] ?? true,
                'sin_leer' => $chat ? $sinLeer[$chat->id] ?? 0 : 0,
                'ultimo' => $m ? ['id' => $m->id, 'texto' => mb_substr($m->texto, 0, 80), 'mio' => $m->lado === self::lado($chat, $yo), 'en' => $m->created_at->toIso8601String()] : null,
            ];
        })->sortBy([
            fn ($a, $b) => ($b['ultimo']['id'] ?? 0) <=> ($a['ultimo']['id'] ?? 0),
            // Las áreas, juntas por obra; los proveedores, solo por nombre.
            fn ($a, $b) => $yo['clave'] === self::LOGISTICA ? 0 : strcmp($a['lugar'], $b['lugar']),
            fn ($a, $b) => strcasecmp(Str::ascii($a['nombre']), Str::ascii($b['nombre'])),
        ])->values()->all();
    }

    // ── Conversación ──

    /** Mensajes en orden: los últimos, los anteriores a uno («antes») o los nuevos desde uno («despues»). */
    public static function conversacion(User|CuentaEmpleado|Proveedor $quien, mixed $desde, mixed $con, mixed $antes = null, mixed $despues = null): array
    {
        $yo = self::elegido($quien, $desde);
        $chat = self::chat($quien->empresa_id, $yo, is_string($con) ? $con : '');
        $otro = self::destinos($quien->empresa_id, $yo)[is_string($con) ? $con : ''] ?? null;
        // Sin chat previo, solo se abre con quien puede hablar.
        abort_if(! $otro && ! $chat, 404, 'No puedes chatear con esa área.');
        $datos = $otro ?? self::buscar($quien->empresa_id, $con);

        $mensajes = collect();
        $hayMas = false;
        if ($chat) {
            $q = ChatMensaje::where('chat_id', $chat->id);
            if ($nuevos = self::id($despues)) {
                $mensajes = $q->where('id', '>', $nuevos)->orderBy('id')->limit(self::POR_VEZ + 1)->get();
                $hayMas = $mensajes->count() > self::POR_VEZ;
                $mensajes = $mensajes->take(self::POR_VEZ);
            } else {
                $mensajes = $q->when(self::id($antes), fn ($w, $id) => $w->where('id', '<', $id))->orderByDesc('id')->limit(self::POR_VEZ + 1)->get();
                $hayMas = $mensajes->count() > self::POR_VEZ;
                $mensajes = $mensajes->take(self::POR_VEZ)->reverse()->values();
            }
        }

        return [
            'con' => ['clave' => $datos['clave'], 'nombre' => $datos['nombre'], 'lugar' => $datos['lugar'], 'personas' => $datos['personas'] ?? null],
            'puede_escribir' => $otro !== null,
            'hay_mas' => $hayMas,
            'mensajes' => $mensajes->map(fn ($m) => self::mensaje($m, self::lado($chat, $yo), $quien))->all(),
        ];
    }

    public static function escribir(User|CuentaEmpleado|Proveedor $quien, mixed $desde, mixed $con, mixed $texto): array
    {
        $yo = self::elegido($quien, $desde);
        $otro = self::destinos($quien->empresa_id, $yo)[is_string($con) ? $con : ''] ?? null;
        abort_unless($otro, 403, 'No puedes escribir a esa área.');
        // Conserva los saltos de línea; quita los caracteres invisibles.
        $texto = is_string($texto) ? trim(preg_replace('/(?!\n)[\p{Cc}\x{200B}\x{202A}-\x{202E}\x{2060}-\x{2069}\x{FEFF}]/u', '', str_replace(["\r\n", "\t"], ["\n", ' '], $texto)) ?? '') : '';
        if ($texto === '') {
            throw ValidationException::withMessages(['texto' => 'Escribe un mensaje.']);
        }
        if (mb_strlen($texto) > self::MAX_TEXTO) {
            throw ValidationException::withMessages(['texto' => 'El mensaje es muy largo (hasta '.self::MAX_TEXTO.' letras).']);
        }

        return DB::transaction(function () use ($quien, $yo, $otro, $texto) {
            $chat = Chat::createOrFirst(['empresa_id' => $quien->empresa_id, 'clave' => self::claveChat($yo, $otro)], self::lados($yo, $otro));
            // Uno por vez: los números de los mensajes salen en orden y nadie se pierde uno.
            Chat::whereKey($chat->id)->lockForUpdate()->first();
            $lado = self::lado($chat, $yo);
            $m = ChatMensaje::create(['chat_id' => $chat->id, 'lado' => $lado, 'autor' => self::persona($quien), 'autor_nombre' => self::nombre($quien), 'texto' => $texto]);

            return self::mensaje($m, $lado, $quien);
        });
    }

    /** Esta persona ya leyó hasta ese mensaje. Nunca retrocede. */
    public static function leer(User|CuentaEmpleado|Proveedor $quien, mixed $desde, mixed $con, mixed $hasta): void
    {
        $yo = self::elegido($quien, $desde);
        $chat = self::chat($quien->empresa_id, $yo, is_string($con) ? $con : '');
        abort_unless($chat, 404, 'Esa conversación no existe.');
        $id = ChatMensaje::where('chat_id', $chat->id)->where('id', '<=', self::id($hasta) ?? 0)->max('id');
        if ($id) {
            DB::statement('INSERT INTO chat_lecturas (chat_id, lado, lector, hasta, created_at, updated_at) VALUES (?, ?, ?, ?, now(), now())
                ON CONFLICT (chat_id, lector, lado) DO UPDATE SET hasta = GREATEST(chat_lecturas.hasta, EXCLUDED.hasta), updated_at = now()',
                [$chat->id, self::lado($chat, $yo), self::persona($quien), $id]);
        }
    }

    /** Para el contador rojo: total, y cuántos en cada uno de sus puntos. */
    public static function sinLeer(User|CuentaEmpleado|Proveedor $quien): array
    {
        $por = self::puntos($quien)->map(fn ($p) => array_sum(self::sinLeerPorChat($quien, $p)));

        return ['total' => $por->sum(), 'por_punto' => (object) $por->all()];
    }

    // ── Ayudas ──

    /** Los que todavía no leyó, por chat. No cuenta los de antes de que entrara a esa área. */
    private static function sinLeerPorChat(User|CuentaEmpleado|Proveedor $quien, array $yo): array
    {
        $chats = self::chatsDe($quien->empresa_id, $yo);
        $r = [];
        foreach ($chats->groupBy(fn (Chat $c) => self::lado($c, $yo)) as $lado => $grupo) {
            $r += DB::table('chat_mensajes as m')
                ->leftJoin('chat_lecturas as l', fn ($j) => $j->on('l.chat_id', 'm.chat_id')->where('l.lector', self::persona($quien))->where('l.lado', $lado))
                ->whereIn('m.chat_id', $grupo->pluck('id'))->where('m.lado', '<>', $lado)
                ->whereRaw('m.id > coalesce(l.hasta, 0)')->where('m.created_at', '>=', $yo['desde'])
                ->groupBy('m.chat_id')->selectRaw('m.chat_id, count(*) as n')->pluck('n', 'chat_id')->all();
        }

        return $r;
    }

    /** @return Collection<int, Chat> */
    private static function chatsDe(int $empresaId, array $yo): Collection
    {
        $q = Chat::where('empresa_id', $empresaId);
        if ($yo['clave'] === self::LOGISTICA) {
            return $q->whereNotNull('proveedor_id')->get();
        }
        if ($yo['proveedor_id'] ?? null) {
            return $q->where('proveedor_id', $yo['proveedor_id'])->get();
        }

        return $q->where(fn ($w) => $w->where(fn ($a) => $a->where('area_a_id', $yo['area_id'])->where('obra_a_id', $yo['obra_id']))
            ->orWhere(fn ($b) => $b->where('area_b_id', $yo['area_id'])->where('obra_b_id', $yo['obra_id'])))->get();
    }

    /** @return Collection<string, array> con quiénes puede hablar ese punto, por clave */
    private static function destinos(int $empresaId, array $yo): Collection
    {
        if ($yo['proveedor_id'] ?? null) {
            return collect([self::puntoLogistica()])->keyBy('clave');
        }
        if ($yo['clave'] === self::LOGISTICA) {
            return Proveedor::where('empresa_id', $empresaId)->where('estado', '<>', Proveedor::ESTADO_INACTIVO)->get()
                ->map(fn ($p) => self::puntoProveedor($p))->keyBy('clave');
        }
        $areas = Area::where('empresa_id', $empresaId)->where('activo', true)->get()->groupBy('tipo');
        $obras = Proyecto::where('empresa_id', $empresaId)->whereNull('proyecto_padre_id')
            ->when($yo['obra_id'], fn ($q, $id) => $q->whereKey($id))->get();
        $personas = self::personas($empresaId);

        return collect($areas[Area::TIPO_CORPORATIVO] ?? [])->map(fn ($a) => self::punto($a, null))
            ->concat($obras->flatMap(fn ($o) => collect($areas[Area::TIPO_PROYECTO] ?? [])->map(fn ($a) => self::punto($a, $o))))
            ->map(fn ($p) => $p + ['personas' => $personas[$p['clave']] ?? 0])
            ->keyBy('clave')->except($yo['clave']);
    }

    /** Cuántas personas con acceso al sistema tiene cada punto (para saber si alguien leerá). */
    private static function personas(int $empresaId): array
    {
        $r = Empleado::where('empleados.empresa_id', $empresaId)->where('empleados.activo', true)->whereNotNull('cuenta_empleado_id')
            ->leftJoin('proyectos as p', 'p.id', 'empleados.proyecto_id')
            ->selectRaw("'a' || area_id || 'o' || coalesce(p.proyecto_padre_id, p.id, 0) as clave, count(distinct cuenta_empleado_id) as n")
            ->groupByRaw('1')->toBase()->pluck('n', 'clave')->all();
        $gerencia = Area::where('empresa_id', $empresaId)->where('del_sistema', true)->where('nombre', Area::GERENTE_GENERAL)->value('id');
        $r["a{$gerencia}o0"] = User::role(User::ROL_GERENTE)->where('empresa_id', $empresaId)->where('activo', true)->count();

        return $r;
    }

    /** El punto de esa clave, esté activo o no, o null. */
    private static function buscar(int $empresaId, mixed $clave): ?array
    {
        if ($clave === self::LOGISTICA) {
            return self::puntoLogistica();
        }
        if (preg_match('/^prov(\d{1,18})$/', (string) $clave, $m)) {
            $p = Proveedor::where('empresa_id', $empresaId)->find((int) $m[1]);

            return $p ? self::puntoProveedor($p) : null;
        }
        if (! preg_match('/^a(\d{1,18})o(\d{1,18})$/', (string) $clave, $m)) {
            return null;
        }
        $area = Area::where('empresa_id', $empresaId)->find((int) $m[1]);
        $obra = (int) $m[2] ? Proyecto::where('empresa_id', $empresaId)->find((int) $m[2]) : null;

        return ! $area || ((int) $m[2] && ! $obra) ? null : self::punto($area, $obra);
    }

    /** El punto desde el que escribe: uno de los suyos (el primero, si no lo dice). */
    private static function elegido(User|CuentaEmpleado|Proveedor $quien, mixed $desde): array
    {
        $puntos = self::puntos($quien);
        abort_if($puntos->isEmpty(), 403, 'No tienes acceso al chat.');
        if ($desde === null || $desde === '') {
            return $puntos->first();
        }

        return $puntos[is_string($desde) ? $desde : ''] ?? abort(403, 'No puedes usar el chat de esa área.');
    }

    private static function punto(Area $a, ?Proyecto $obra, ?CarbonInterface $desde = null): array
    {
        return ['clave' => "a{$a->id}o".($obra?->id ?? 0), 'nombre' => $a->nombre, 'lugar' => $obra ? "{$obra->codigo} — {$obra->nombre}" : 'Oficina central',
            'area_id' => $a->id, 'obra_id' => $obra?->id, 'desde' => $desde ?? now()];
    }

    private static function puntoLogistica(?CarbonInterface $desde = null): array
    {
        return ['clave' => self::LOGISTICA, 'nombre' => 'Logística', 'lugar' => 'Oficina central', 'area_id' => null, 'obra_id' => null, 'desde' => $desde ?? now()];
    }

    private static function puntoProveedor(Proveedor $p): array
    {
        return ['clave' => "prov{$p->id}", 'nombre' => $p->razon_social, 'lugar' => "RUC {$p->ruc}", 'area_id' => null, 'obra_id' => null, 'desde' => $p->created_at, 'proveedor_id' => $p->id];
    }

    private static function chat(int $empresaId, array $yo, string $con): ?Chat
    {
        return Chat::where('empresa_id', $empresaId)->where('clave', self::claveChat($yo, ['clave' => $con]))->first();
    }

    /** Los dos lados en orden: «a12o3|a5o0» o «logistica|prov7». */
    private static function claveChat(array $yo, array $otro): string
    {
        $c = [$yo['clave'], $otro['clave']];
        sort($c, SORT_STRING);

        return implode('|', $c);
    }

    private static function lados(array $yo, array $otro): array
    {
        if ($id = $yo['proveedor_id'] ?? $otro['proveedor_id'] ?? null) {
            return ['proveedor_id' => $id];
        }
        [$a, $b] = strcmp($yo['clave'], $otro['clave']) < 0 ? [$yo, $otro] : [$otro, $yo];

        return ['area_a_id' => $a['area_id'], 'obra_a_id' => $a['obra_id'], 'area_b_id' => $b['area_id'], 'obra_b_id' => $b['obra_id']];
    }

    private static function lado(Chat $c, array $yo): string
    {
        return explode('|', $c->clave)[0] === $yo['clave'] ? 'a' : 'b';
    }

    private static function otraClave(Chat $c, array $yo): string
    {
        return explode('|', $c->clave)[self::lado($c, $yo) === 'a' ? 1 : 0];
    }

    private static function mensaje(ChatMensaje $m, string $miLado, User|CuentaEmpleado|Proveedor $quien): array
    {
        return ['id' => $m->id, 'texto' => $m->texto, 'autor' => $m->autor_nombre, 'mio' => $m->lado === $miLado,
            'yo' => $m->autor === self::persona($quien), 'en' => $m->created_at->toIso8601String()];
    }

    private static function persona(User|CuentaEmpleado|Proveedor $quien): string
    {
        return match (true) {
            $quien instanceof User => 'staff',
            $quien instanceof Proveedor => 'proveedor',
            default => 'empleado',
        }.":{$quien->id}";
    }

    private static function nombre(User|CuentaEmpleado|Proveedor $quien): string
    {
        return match (true) {
            $quien instanceof User => $quien->name,
            $quien instanceof Proveedor => $quien->razon_social,
            default => $quien->nombreCompleto(),
        };
    }

    private static function id(mixed $v): ?int
    {
        return is_scalar($v) && preg_match('/^[1-9]\d{0,17}$/', (string) $v) ? (int) $v : null;
    }
}
