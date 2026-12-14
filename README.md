# PROYECT_1

Plantilla base: Laravel 12 + Vue 3 + Element Plus, con login, roles/permisos (RBAC) y doble actor (`empleado` + `staff`) ya funcionando. Sin lógica de dominio todavía — es el punto de partida, derivada de otro proyecto real (sistema de papeletas de salida) al que se le sacó todo lo específico del negocio, dejando solo el esqueleto reusable.

## Stack

- **Backend**: `laravel-api/` — Laravel 12, Sanctum (tokens), spatie/laravel-permission, PostgreSQL.
- **Frontend**: `vue-front/` — Vue 3 + Vite, Element Plus, Pinia (con persistencia), Vue Router, Tailwind v4.
- **Base de datos**: PostgreSQL en Docker (`docker/docker-compose.yml`), puerto `5435` para no chocar con otros proyectos locales.

## Arrancar en local

```bash
# 1. Base de datos
cd docker && docker compose up -d

# 2. Backend
cd ../laravel-api
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate --force
php artisan db:seed --force      # roles, ubigeo INEI y usuario de prueba
php artisan storage:link          # para que se vean los logos de las empresas
php artisan serve --port=8002

# 3. Frontend (otra terminal)
cd ../vue-front
cp .env.example .env
npm install
npm run dev
```

Frontend en `http://localhost:3008`, backend en `http://127.0.0.1:8002`.

## Usuario de prueba (staff)

- Correo: `admin@proyecto1.local`
- Contraseña: `Admin1234!`
- Rol: `admin` (todos los permisos)

También hay un `empleado` de prueba: `empleado@proyecto1.local` / `Empleado1234!`.

## Qué ya está armado

- **Doble actor** (`App\Models\User` = staff, `App\Models\Empleado` = empleado), cada uno con su propio login (`/api/auth/staff/login`, `/api/auth/empleado/login`) y su propio token Sanctum. El middleware `actor:staff`/`actor:empleado` evita que un token de un actor entre a rutas del otro.
- **RBAC mínimo**: permisos `usuarios.administrar` y `roles.administrar`, rol `admin` (todos los permisos) y un rol `editor` de ejemplo (sin permisos) para mostrar el patrón — ajustar/expandir en `database/seeders/RolesPermissionsSeeder.php`. **Regla a mantener**: cada permiso nuevo que se agregue, sumarlo también al array de `admin` en ese seeder.
- **CRUD de usuarios de staff** (`/staff/usuarios`) con **soporte de múltiples roles por usuario**, ya conectado a una pantalla real (`vue-front/src/views/staff/Usuarios.vue`).
- **Patrón de permisos en el sidebar**: `StaffLayout.vue` arma el menú a partir de un array `NAV` donde cada ítem declara qué permiso necesita — agregar ahí cada pantalla nueva.
- **Utilidades genéricas reusables** (sin lógica de negocio, listas para usar cuando haga falta):
  - `ImportController` (`app/Http/Controllers/ImportController.php`) — patrón de import masivo por CSV: detección de delimitador (`,`/`;`), normalización de encoding (Windows-1252 → UTF-8) y de literales `"NULL"`, parseo de fechas en formato `D/M/Y`. El método `empleados()` es un ejemplo mínimo (upsert por DNI) — copiá el patrón para cualquier otra entidad.
  - `PdfConQrGenerator` (`app/Services/PdfConQrGenerator.php`) — genera PDFs con dompdf (PHP puro, sin binarios externos) y códigos QR con `bacon/bacon-qr-code` en SVG (sin depender de `ext-gd`, pensado para hosting compartido). Vista de ejemplo en `resources/views/documentos/ejemplo.blade.php`.
  - `usePaginacion` (composable), `coincideTexto`/`requerido` (utils), sidebar responsive con drawer mobile y dark mode.

## Qué falta para el dominio real

Ninguna tabla ni pantalla de negocio en sí — esto es intencional, es la plantilla pelada. Al definir el dominio real: tablas y modelos propios, controllers con sus permisos (mismo patrón que `UserController`), y las pantallas correspondientes en `views/empleado/` (self-service) y `views/staff/` (gestión/aprobación).
