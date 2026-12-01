# LectoPlay

**Sistema web para reforzar la comprensi?n lectora de estudiantes de primaria de la I.E. N.? 1221 Mar?a Parado de Bellido.**

LectoPlay forma parte de un proyecto de tesis de Ingenier?a de Sistemas. Combina lecturas, evaluaci?n, seguimiento del progreso y gamificaci?n para apoyar las dimensiones literal, inferencial y cr?tica de la comprensi?n lectora.

## Estado del sistema

### Estudiante

- Inicio de sesi?n con control de acceso por rol y estado de la cuenta.
- Diagn?stico inicial con lecturas y preguntas, guardado de respuestas, resultado y asignaci?n del nivel actual. El acceso al panel y a las actividades est? sujeto al estado del diagn?stico.
- Panel con actividades disponibles para el nivel actual, puntos y logros.
- Resoluci?n de actividades, guardado de respuestas, entrega, resultados e historial de intentos.
- Consulta del progreso y de la evoluci?n del desempe?o.
- Adaptaci?n del nivel seg?n el rendimiento en bloques de tres actividades elegibles: el sistema eval?a si corresponde subir, mantener o bajar el nivel y registra la decisi?n y las actividades consideradas.
- Registro de puntos por actividades seg?n las reglas implementadas. El corte de intentos anteriores se configura en `config/gamification.php`; debe revisarse antes de usar una base de datos distinta.

### Docente

- Panel y listado filtrable de estudiantes asignados.
- Seguimiento individual del diagn?stico, las actividades, la evoluci?n y las adaptaciones de nivel.
- Seguimiento grupal de participaci?n, comprensi?n y evoluci?n, adem?s de alertas acad?micas.
- Consulta del cat?logo de actividades, su contenido, preguntas y desempe?o. El m?dulo docente disponible es de consulta.

### Administrador

- Acceso a un panel b?sico protegido por rol. La ruta actual muestra una vista general; no se documentan funciones de administraci?n adicionales.

## Tecnolog?as y requisitos

- PHP 8.2 o compatible y Composer.
- Laravel 12 y vistas Blade.
- Node.js y npm para Vite, Tailwind CSS y los recursos frontend.
- MySQL o MariaDB para el esquema de aplicaci?n incluido en el respaldo SQL. El respaldo `bdlectoplay_actual.sql` indica MariaDB 10.4.32.
- Extensiones PHP necesarias para Laravel y la conexi?n MySQL; para las pruebas con SQLite, tambi?n `pdo_sqlite`.

## Instalaci?n local

### 1. Obtener el proyecto e instalar dependencias

```bash
git clone https://github.com/diegoortega1-oss/LectoplayT.git
cd LectoplayT
composer install
npm install
```

### 2. Configurar el entorno

Copia `.env.example` a `.env` si a?n no existe y genera la clave de la aplicaci?n:

```powershell
Copy-Item .env.example .env
php artisan key:generate
```

El archivo de ejemplo usa SQLite y controladores de base de datos para sesiones, cach? y cola. Para utilizar el respaldo de la aplicaci?n en una instalaci?n local nueva, configura MySQL o MariaDB y, por ejemplo, controladores que no requieran las tablas auxiliares de Laravel:

```env
APP_NAME=LectoPlay
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=bdlectoplay
DB_USERNAME=root
DB_PASSWORD=

SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=sync
```

Ajusta las credenciales a tu entorno. No publiques el archivo `.env` ni credenciales reales.

### 3. Preparar la base de datos

1. Crea una base de datos vac?a, por ejemplo `bdlectoplay`, en MySQL o MariaDB.
2. Revisa e importa `database/backups/bdlectoplay_actual.sql` con phpMyAdmin o una herramienta equivalente. El repositorio contiene otros respaldos hist?ricos en `database/backups/`.
3. Comprueba que la configuraci?n de `.env` apunte a esa base y revisa los usuarios y datos importados antes de utilizarla. El respaldo contiene datos, por lo que debe tratarse como informaci?n potencialmente sensible.
4. Revisa `config/gamification.php` y su corte de intentos antes de activar la asignaci?n de puntos en otro entorno.

**Limitaci?n de instalaci?n:** las migraciones del repositorio no crean todas las tablas propias de LectoPlay. El respaldo indicado ya incluye `actividad_intento.puntos_obtenidos`, mientras que una migraci?n tambi?n intenta agregar esa columna. Por ello, no ejecutes `php artisan migrate` ni `composer setup` indiscriminadamente despu?s de importarlo: primero revisa el esquema y el historial de migraciones. Si cambias sesiones, cach? o cola a controladores de base de datos, prepara adem?s sus tablas de Laravel de forma compatible con tu instalaci?n. El seeder predeterminado crea un usuario de la tabla `users` de Laravel, no configura las cuentas de la tabla `usuario` que utiliza el acceso de LectoPlay.

### 4. Compilar recursos e iniciar

```bash
npm run build
php artisan serve
```

Abre `http://127.0.0.1:8000`; la p?gina inicial redirige al inicio de sesi?n. Para desarrollar con recarga de recursos, ejecuta `npm run dev` en otra terminal en lugar de compilar con `npm run build`.

## Pruebas

```bash
php artisan test
```

`phpunit.xml` configura SQLite en memoria, sesiones y cach? en memoria y cola s?ncrona. Las pruebas de funcionalidades crean esquemas de prueba espec?ficos; sus resultados no sustituyen la comprobaci?n de la importaci?n y los flujos sobre MySQL o MariaDB.

## Estructura principal

```text
app/
  Http/Controllers/    Autenticaci?n y m?dulos de estudiante y docente
  Http/Middleware/     Control de roles y acceso al diagn?stico
  Models/              Modelos de la aplicaci?n
  Services/            Diagn?stico, adaptaci?n y seguimiento docente
database/
  backups/             Respaldos SQL
  migrations/          Migraciones de Laravel y de puntos por intento
  seeders/             Seeders disponibles
resources/
  views/               Vistas Blade de autenticaci?n, estudiante y docente
  css/ y js/           Recursos procesados por Vite
routes/web.php         Rutas web y restricciones de acceso
tests/                 Pruebas unitarias y de funcionalidades
```

## Datos y seguridad

Los respaldos pueden incluir cuentas y registros de estudiantes. Rev?salos y anonim?zalos antes de compartirlos o utilizarlos fuera del entorno autorizado. Utiliza una base separada para pruebas y protege las credenciales y los datos personales.
