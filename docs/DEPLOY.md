# Agenda IC — Guía de despliegue en producción

Guía paso a paso para poner Agenda IC en el VPS de producción, en el subdominio
`agenda.imperiocomercial.com.ar`. Pensada para seguirse de punta a punta sin
conocimiento previo del proyecto. Nada de esto se ejecutó desde acá: son los
pasos a correr vos mismo en el panel y por SSH.

Contexto importante (ver también `CLAUDE.md`): el VPS sirve **todos** los
dominios desde el mismo `public_html` y no se puede asignar un document root
distinto por dominio. Por eso Agenda IC vive en `public_html/agenda/` y el
subdominio se enruta por `.htaccess` (paso 2), y por eso sus carpetas privadas
(`app/`, `cron/`, `sql/`, `vendor/`, `storage/`, `docs/`, `.env`, `composer.*`,
`.git`) quedan bloqueadas por el `.htaccess` propio del proyecto, que ya viaja
en el repo.

**Antes de seguir, confirmá que el vhost de `public_html` tenga
`AllowOverride All`** (o al menos `AllowOverride All` para `Options` y
`FileInfo`/`AuthConfig`). Si está en `AllowOverride None` o restringido, el
`.htaccess` del paso 2 **y** el `.htaccess` propio de `agenda/` se ignoran
en silencio: el subdominio no enruta, y peor, las carpetas privadas (`.env`,
`app/`, `sql/`, etc.) quedan accesibles desde el navegador sin ningún aviso de
error. Este VPS ya tuvo una caída por esto mismo con otro proyecto — no es un
riesgo teórico.

---

## 1. Subdominio y certificado SSL

1. En el panel de hosting, dar de alta el subdominio `agenda.imperiocomercial.com.ar`.
   No hace falta (ni conviene) crearle un document root propio: va a resolver
   contra `public_html/agenda/` por el bloque de `.htaccess` del paso 2.
2. Emitir certificado SSL para ese subdominio (Let's Encrypt o el que use el
   panel). **Es obligatorio**: sin HTTPS no funcionan ni la instalación como
   PWA ni las notificaciones push (Service Workers y Web Push solo corren en
   contexto seguro).
3. Verificar que `https://agenda.imperiocomercial.com.ar` ya devuelva algo
   (aunque sea un 403 o el contenido de otro sitio) antes de seguir, para
   confirmar que el certificado y el subdominio están activos.

## 2. Enrutar el subdominio dentro del `.htaccess` compartido

El archivo [`docs/snippet-htaccess-subdominio.conf`](snippet-htaccess-subdominio.conf)
tiene el bloque exacto a pegar en el `.htaccess` **compartido** de
`public_html` (el que ya usan los demás sitios de este VPS), con instrucciones
de en qué posición va:

```apache
RewriteCond %{HTTP_HOST} ^agenda\.imperiocomercial\.com\.ar$ [NC]
RewriteCond %{REQUEST_URI} !^/agenda/
RewriteRule ^(.*)$ /agenda/$1 [L]
```

Puntos clave:

- Va **después** de `RewriteEngine On` y **antes** de cualquier regla general
  de reescritura de los otros sitios (si una regla general matchea primero y
  corta con `[L]`, esta nunca se evalúa). Si ya hay bloques parecidos para
  otros subdominios, este puede ir junto a ellos.
- La segunda condición (`!^/agenda/`) evita un bucle de redirección: sin
  ella, una vez reescrito a `/agenda/...` la regla se volvería a aplicar
  sobre esa misma URL.
- No toca ningún otro `Directory`/`Location` del `.htaccess` compartido, así
  que no debería romper otros sitios — pero verificalo igual después (punto
  "Verificación" más abajo).

Después de guardar el `.htaccess` compartido, probá:

- `https://agenda.imperiocomercial.com.ar/` → el login de Agenda IC (o un 404
  si todavía no clonaste el repo: eso también confirma que el *routing* ya
  funciona).
- `https://agenda.imperiocomercial.com.ar/sw.js` y
  `.../manifest.webmanifest` → deben servir los archivos de `agenda/`, no
  un 404 ni el contenido de otro sitio.
- Los demás dominios/subdominios de este VPS siguen respondiendo igual que
  antes de tocar el `.htaccess`.

## 3. Base de datos

Por SSH o por el panel (phpMyAdmin/Adminer):

```sql
CREATE DATABASE c2881399_agenda CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE USER 'c2881399_agenda'@'localhost' IDENTIFIED BY 'una-contraseña-larga-y-random';
GRANT ALL PRIVILEGES ON c2881399_agenda.* TO 'c2881399_agenda'@'localhost';
FLUSH PRIVILEGES;
```

El usuario queda con permisos **solo sobre esa base** (no `ALL PRIVILEGES` a
nivel servidor). Guardá la contraseña: va en el `.env` del paso 5.

## 4. Clonar el repo en `public_html`

Por SSH, parado en `public_html`:

```bash
cd public_html
git clone https://github.com/danqueve/agenda_daq.git agenda
# queda en public_html/agenda (el repo se llama agenda_daq, la carpeta "agenda")
```

Si el repo es privado, `git clone` por HTTPS va a pedir usuario/token. Para no
depender de eso en cada `git pull`, lo más prolijo es una **deploy key SSH**:

1. En el servidor: `ssh-keygen -t ed25519 -C "agenda-daq-vps" -f ~/.ssh/agenda_daq_deploy` (sin passphrase, para que el cron de actualización no la pida).
2. Copiar el contenido de `~/.ssh/agenda_daq_deploy.pub` a GitHub → repo `agenda_daq` → **Settings → Deploy keys → Add deploy key** (con o sin permiso de escritura, no hace falta escritura).
3. Agregar a `~/.ssh/config` del servidor:
   ```
   Host github-agenda-daq
       HostName github.com
       User git
       IdentityFile ~/.ssh/agenda_daq_deploy
   ```
4. Clonar con `git clone github-agenda-daq:danqueve/agenda_daq.git agenda` (o, si ya
   clonaste por HTTPS, `git remote set-url origin github-agenda-daq:danqueve/agenda_daq.git`).

### Composer con el binario de PHP 8.x correcto

El PHP de consola por defecto del VPS es 5.6 y no puede correr este proyecto
(`composer.json` pide PHP ≥ 8.3). Hay que ubicar el binario de PHP 8.x que
tenga el panel y usarlo explícitamente:

```bash
# Buscar binarios de PHP 8.x disponibles (los nombres varían según el panel):
ls /opt/cpanel/ea-php8*/root/usr/bin/php 2>/dev/null   # cPanel/WHM (EasyApache)
ls /usr/local/php8*/bin/php 2>/dev/null                # DirectAdmin / CloudLinux
ls /opt/alt/php8*/usr/bin/php 2>/dev/null               # CloudLinux (alt-php)
ls /opt/plesk/php/8*/bin/php 2>/dev/null                # Plesk
whereis php8.3 php8.3-cli 2>/dev/null
# Si ya hay cron de la agenda, la ruta de PHP 8 es la que usa:
crontab -l -u c2881399 | grep -i php
```

En este VPS **no** existe `/opt/cpanel/ea-php8*`. Cada versión de PHP vive en
`/opt/php8-X/` (se ve con `ps -eo args | grep "php-fpm: master"`); el PHP 8.3 de
consola es **`/opt/php8-3/bin/php`** y su log de errores `/var/log/php83-fpm.log`.

Con la ruta encontrada (ejemplo: `/opt/cpanel/ea-php83/root/usr/bin/php`):

```bash
cd public_html/agenda
/opt/cpanel/ea-php83/root/usr/bin/php /usr/local/bin/composer install --no-dev --optimize-autoloader
```

Si no hay `composer.phar` instalado globalmente, bajalo primero:
`curl -sS https://getcomposer.org/installer | /ruta/php8 --`. Guardá la ruta
del PHP 8.x encontrada acá: la vas a volver a necesitar para el cron del
punto 6.

## 5. Configuración, esquema y claves

```bash
cd public_html/agenda
cp .env.example .env
```

Editar `.env` con los datos reales:

```
DB_HOST=localhost
DB_NAME=c2881399_agenda
DB_USER=c2881399_agenda
DB_PASS=la-contraseña-del-paso-3

APP_URL=https://agenda.imperiocomercial.com.ar
APP_TZ=America/Argentina/Tucuman

VAPID_PUBLIC=
VAPID_PRIVATE=
VAPID_SUBJECT=mailto:danqueve@gmail.com
```

Importar el schema (ya incluye todas las tablas y columnas de las Fases 1 a
5, incluida `compromisos` — en una instalación nueva **no** hace falta tocar `sql/migrations/`, esa
carpeta es solo para cuando este mismo despliegue ya esté en producción y una
fase futura agregue un cambio incremental):

```bash
mysql -u c2881399_agenda -p c2881399_agenda < sql/schema.sql
```

Si la instalación ya existe, ejecutar la migración de compromisos con el PHP
8.x explícito para la conexión que usa el servidor:

```bash
mysql -u c2881399_agenda -p c2881399_agenda < sql/migrations/005_compromisos.sql
```

Para sumar el estado «reprogramado», el último aviso por WhatsApp y ampliar `config.valor`
(plantillas de WhatsApp), ejecutar también, una sola vez:

```bash
mysql -u c2881399_agenda -p c2881399_agenda < sql/migrations/007_compromisos_reprogramado_avisos.sql
```

Para la vista Pagos › Cobradores (cobrador por compromiso), una sola vez y **antes** del `git pull` que trae ese
código, porque las consultas de pagos ya usan la columna:

```bash
cd /home/c2881399/public_html/agenda
sudo -u c2881399 git fetch origin
sudo -u c2881399 git show origin/main:sql/migrations/010_compromisos_cobrador.sql | mysql c2881399_agenda
```

La tabla `compromisos` usa `ON DELETE CASCADE` hacia `contactos`: al eliminar
un contacto también se eliminan sus compromisos de pago.

Crear tu usuario de la app (pide usuario y contraseña por consola, con el PHP 8.x explícito):

```bash
/opt/php8-3/bin/php cron/crear_usuario.php
```

Generar las claves VAPID para push y pegarlas en `.env` (`VAPID_PUBLIC` y `VAPID_PRIVATE`):

```bash
/opt/php8-3/bin/php cron/generar_vapid.php
```

## 5b. Integración opcional con SAS Imperio (solo lectura)

Permite buscar clientes de SAS Imperio por celular, DNI o apellido/nombre desde
**Nueva consulta** y **Pagos → Nuevo compromiso**, vincular contactos existentes y mostrar
en cada compromiso lo que dice SAS (cuotas vencidas, saldo, último pago y el cobrador
asignado). La base de SAS está en el mismo servidor MySQL. **La Agenda nunca escribe en
SAS**: toda consulta pasa por `SasDb::get()`, que además abre la sesión en `READ ONLY`. Si
`SAS_DB_NAME` queda vacío o SAS no responde, la Agenda funciona igual, sin esos datos.

Datos de producción:

| Dato | Valor |
|---|---|
| Base de SAS | `c2881399_credit` (en `public_html/creditos/config/conexion.local.php`) |
| Usuario de solo lectura | `c2881399_agendasas` |
| Clave | solo en el `.env` de la agenda |

`c2881399_sasro` es de **otro proyecto**: no usarlo ni cambiarle la clave.

1. Permisos del usuario de solo lectura, con `sql/sas_usuario_solo_lectura.sql`. El script
   llama al usuario `agenda_sas_ro`: en producción reemplazarlo por `c2881399_agendasas`.
   Se ejecuta como root por SSH (`mysql` entra sin clave), en el servidor y también en local.
   Se hace por SQL porque el panel solo da permisos sobre la base entera, no sobre una
   tabla o columna; por eso este usuario no aparece en el panel.

   - Si el usuario **no existe**, crearlo antes con una clave al azar:

     ```bash
     CLAVE=$(openssl rand -hex 20); echo "$CLAVE"
     mysql -e "CREATE USER 'c2881399_agendasas'@'localhost' IDENTIFIED BY '$CLAVE';"
     ```

   - Si **ya existe** con `SELECT` sobre las tablas enteras (`ic_clientes`, `ic_usuarios`),
     quitárselo **antes** de correr el script, para que quede solo lo que dice el script:

     ```bash
     mysql -e "REVOKE SELECT ON \`c2881399_credit\`.\`ic_clientes\` FROM 'c2881399_agendasas'@'localhost'; REVOKE SELECT ON \`c2881399_credit\`.\`ic_usuarios\` FROM 'c2881399_agendasas'@'localhost';"
     ```

     **El orden importa:** un `REVOKE` sobre la tabla entera borra también los permisos por
     columna de esa tabla. Si se hace después del script, `ic_clientes` e `ic_usuarios` quedan sin
     ningún permiso y SAS deja de funcionar (la búsqueda, el cobrador y los chips); se arregla
     volviendo a correr el script. Si el `REVOKE` responde `ERROR 1147`, esos permisos ya no estaban:
     seguí con el script.

   Después, correr el script con el nombre de producción y sin la línea `CREATE USER` (el usuario ya existe):

   ```bash
   sed -e "s/agenda_sas_ro/c2881399_agendasas/g" -e "/CREATE USER/d" sql/sas_usuario_solo_lectura.sql > /tmp/sas_grants.sql
   mysql < /tmp/sas_grants.sql
   ```

   El script da `SELECT` solo sobre estas columnas:

   | Tabla | Columnas | Para qué |
   |---|---|---|
   | `ic_clientes` | `id, nombres, apellidos, dni, telefono, telefono_alt, localidad, estado, cobrador_id` | Buscar y vincular contactos por DNI, celular o nombre, y saber qué cobrador tienen |
   | `ic_usuarios` | `id, nombre, apellido` | Nombre del cobrador asignado |
   | `ic_creditos` | `id, cliente_id, estado` | Créditos activos (`EN_CURSO` y `MOROSO`) |
   | `ic_cuotas` | `id, credito_id, fecha_vencimiento, monto_cuota, saldo_pagado, estado` | Saldo, cuotas vencidas impagas y atraso de la más vieja |
   | `ic_pagos_confirmados` | `cuota_id, fecha_jornada, monto_total, revertido` | Último pago confirmado (sin los revertidos) |
   | `ic_pagos_temporales` | `cuota_id, fecha_registro, fecha_jornada, monto_total, estado` | Pagos informados por el cobrador que esperan aprobación |

   No se lee CUIL, dirección, coordenadas, token de acceso ni mora; de los usuarios de SAS,
   solo el nombre. Verificar con `SHOW GRANTS FOR 'c2881399_agendasas'@'localhost';` (solo
   `SELECT`, por columnas).

2. Probar: la lectura debe funcionar y la escritura debe dar `ERROR 1142 ... command denied`.

   ```bash
   mysql -u c2881399_agendasas -p"$CLAVE" c2881399_credit -e "SELECT COUNT(*) FROM ic_clientes;"
   mysql -u c2881399_agendasas -p"$CLAVE" c2881399_credit -e "UPDATE ic_clientes SET nombres = nombres WHERE id = 0;"
   ```

3. Completar en `public_html/agenda/.env` (y `chown c2881399:c2881399 .env` si se editó como root):

   ```
   SAS_DB_HOST=localhost
   SAS_DB_NAME=c2881399_credit
   SAS_DB_USER=c2881399_agendasas
   SAS_DB_PASS=<la clave>
   ```

   Si `SAS_DB_NAME` queda vacío, el buscador no aparece. En local, también con el usuario de
   solo lectura, no con `root`.

4. Ejecutar una sola vez `sql/migrations/006_contactos_sas.sql` (agrega `dni` y
   `sas_cliente_id` a `contactos`), `sql/migrations/008_sas_resumen_cache.sql` (caché del
   resumen, 10 minutos; se puede vaciar sin perder nada) y
   `sql/migrations/009_cobrador_nombre.sql` (agrega `cobrador_nombre` a `contactos`).

5. Probar la conexión con PHP 8 (ver "Composer con el binario de PHP 8.x correcto"):

   ```bash
   cd public_html/agenda
   /opt/php8-3/bin/php -r 'require "app/sas.php"; $p = SasDb::get(); echo $p ? "Conectado\n" : "NO conecta\n"; if ($p) print_r(sas_buscar_clientes($p, "Perez"));'
   ```

   Si la app muestra "No se pudo consultar SAS Imperio", el log de errores de
   PHP (`/var/log/php83-fpm.log`) tiene la línea `SAS Imperio: no se pudo conectar: …`.
   Los errores de los endpoints quedan ahí como `Agenda API …`:
   `grep "Agenda API" /var/log/php83-fpm.log | tail -5`.

6. Vincular los contactos que ya existen:

   ```bash
   /opt/php8-3/bin/php cron/vincular_sas.php            # --simular: muestra qué haría, no escribe
   /opt/php8-3/bin/php cron/vincular_sas.php --aplicar  # escribe sas_cliente_id y el cobrador (solo en la Agenda)
   /opt/php8-3/bin/php cron/vincular_sas.php --solo=12,15 --aplicar  # solo esos contactos de la Agenda
   ```

   Vincula solo si hay **una** coincidencia (primero DNI exacto, después celular). Si hay varias,
   o el cliente de SAS ya está vinculado a otro contacto, lo lista para revisión manual.

Notas de lectura: el saldo y los montos vencidos se muestran **sin mora** (la mora la calcula
SAS con su propia regla) y los días de atraso son **hábiles** (lunes a sábado, sin feriados),
igual que en SAS.

## 6. Permisos de carpetas de escritura

El usuario con el que corre PHP (Apache/PHP-FPM) necesita escribir en:

```bash
mkdir -p storage/logs storage/backups
chmod 750 storage storage/logs storage/backups
```

(Ajustá el *owner* si el proceso de PHP corre con un usuario distinto al tuyo
por SSH — en cPanel normalmente coincide con el usuario de la cuenta.)

## 7. Tareas programadas (crontab)

`crontab -e` (como `c2881399`) y agregar, con el PHP 8.3 del punto 4
(`/opt/php8-3/bin/php`) y la carpeta real del proyecto:

```cron
# Recordatorios push, cada 10 minutos
*/10 * * * * /opt/php8-3/bin/php /home/c2881399/public_html/agenda/cron/push_recordatorios.php >> /dev/null 2>&1

# Backup diario de la base de datos, 3:30 AM hora de Argentina
30 3 * * * /opt/php8-3/bin/php /home/c2881399/public_html/agenda/cron/backup.php >> /dev/null 2>&1
```

No hace falta redirigir la salida a un log propio: ambos scripts ya escriben
en `storage/logs/push.log` y `storage/logs/backup.log` respectivamente.

### Backup

`cron/backup.php` hace `mysqldump` de `c2881399_agenda`, lo comprime
(`.sql.gz`) y lo guarda en `storage/backups/` (bloqueada por `.htaccess`,
nunca accesible por navegador), borrando automáticamente lo que tenga más de
14 días. Si el servidor no tiene `mysqldump` en el `PATH` del usuario del
cron, agregá en `.env`:

```
MYSQLDUMP_BIN=/ruta/a/mysqldump
```

Para restaurar un backup puntual:

```bash
gunzip -c storage/backups/c2881399_agenda_2026-01-15_033000.sql.gz | mysql -u c2881399_agenda -p c2881399_agenda
```

## 8. Checklist de verificación

- [ ] `https://agenda.imperiocomercial.com.ar/app/db.php` → **403**
- [ ] `https://agenda.imperiocomercial.com.ar/.env` → **403**
- [ ] `https://agenda.imperiocomercial.com.ar/sql/schema.sql` → **403**
- [ ] `https://agenda.imperiocomercial.com.ar/docs/DESIGN.md` → **403**
- [ ] `https://agenda.imperiocomercial.com.ar/composer.json` → **403**
- [ ] Login con el usuario creado en el paso 5 funciona.
- [ ] Instalar la PWA desde Safari en iPhone (Compartir → Agregar a inicio) y
      desde Chrome en Android/PC (ícono de instalar en la barra de
      direcciones) — en ambos casos abre a pantalla completa, sin barra del
      navegador.
- [ ] En Ajustes → Notificaciones, activar el interruptor y tocar "Enviar
      prueba": la notificación llega al dispositivo.
- [ ] Los otros sitios del VPS (los que comparten `public_html`) siguen
      funcionando igual que antes del paso 2.
- [ ] Crear un compromiso, resolverlo como pagado/parcial/incumplido y
      comprobar que aparece en Hoy, Calendario, Pagos y la ficha.
- [ ] Probar el cron con el binario PHP 8.x explícito y verificar
      `storage/logs/push.log`.

## 9. Flujo de actualización (cada vez que haya una fase nueva)

```bash
cd /home/c2881399/public_html/agenda
# Siempre como el usuario de la cuenta, NUNCA como root: un pull como root deja
# archivos de root en .git y el próximo pull falla con "permisos insuficientes".
sudo -u c2881399 git pull origin main
# Si ya pasó: chown -R c2881399:c2881399 /home/c2881399/public_html/agenda

# Si el pull trae una migración nueva en sql/migrations/, aplicarla:
mysql c2881399_agenda < sql/migrations/00X_nombre.sql

# Solo si composer.lock cambió en este pull:
/opt/php8-3/bin/php /usr/local/bin/composer install --no-dev --optimize-autoloader

# Si cambiaron assets/css, assets/js o assets/vendor en este pull:
# subir el número de CACHE_VERSION al principio de sw.js, para que el
# Service Worker invalide el cache viejo en los dispositivos ya instalados.
```

No hace falta reiniciar nada del lado del servidor (Apache/PHP-FPM) para que
los cambios de PHP tomen efecto; el único "cache" a invalidar manualmente es
el de `sw.js` del lado del cliente.
