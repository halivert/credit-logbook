# Despliegue en Laravel Forge

Forge administra el servidor (Ubuntu): nginx, PHP-FPM, MariaDB, Redis, el
certificado TLS, el worker de colas y el scheduler.

## 1. Servidor

Al crear el servidor en Forge:

- **PHP 8.4**
- **Base de datos: MySQL 8.4 LTS** (`DB_CONNECTION=mysql`). Forge no ofrece
  MariaDB; la app funciona igual con las dos (migraciones, pruebas y
  respaldos probados en MySQL 8.4). Sail usa MariaDB 10.11.
- Node se instala con el servidor. La app exige **Node 24** (`.npmrc` tiene
  `engine-strict`): revisa con `node -v` y, si hace falta, cámbialo en
  *Server › PHP / Node*.

## 2. Sitio

1. Crea el sitio `tarjetero.halivert.dev`, conectado a este repositorio,
   rama `main`, con *web directory* `/public`, **Website isolation** con el
   usuario `tarjetero` y **zero downtime deployments**: corre con su propio
   usuario de Linux, vive en `/home/tarjetero/tarjetero.halivert.dev` y la
   versión activa está en `current/` dentro de esa carpeta. Las rutas de esta
   guía asumen eso.
2. **SSL**: emite el certificado de Let's Encrypt y activa la redirección de
   HTTP a HTTPS.
3. **Database**: crea la base `tarjetero` y un usuario solo para ella.

## 3. Variables de entorno

Forge copia `.env.example`, que ya trae los valores de producción. En
*Environment* solo llena lo que está vacío y revisa lo marcado:

| Variable | Valor |
|---|---|
| `APP_KEY` | `php artisan key:generate --show` (Forge suele ponerla) |
| `PASSKEYS_USER_HANDLE_SECRET` | `openssl rand -hex 32` |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | los de la base que creaste en Forge |
| `MAIL_PASSWORD` | la API key de Resend (ver "Correo") |
| `SECURITY_ALERT_EMAIL` | tu correo |
| `PRIVACY_OWNER`, `PRIVACY_EMAIL` | tu nombre y un correo que revises |
| `SECURITY_CONTACT` | opcional: correo para reportar vulnerabilidades en `/.well-known/security.txt`; si no, `PRIVACY_EMAIL` |
| `PRICING_PAGE` | `false` hasta poder cobrar; `true` muestra `/precios` |
| `BACKUP_AGE_RECIPIENT` | tu llave pública de age (ver "Respaldos cifrados") |
| `APP_URL` | revisa que sea el dominio del sitio |

**Guarda la `APP_KEY` en un gestor de contraseñas.** Los nombres, conceptos,
límites y saldos se guardan cifrados con ella: si se pierde, no se pueden
recuperar ni desde un respaldo (ver "Datos cifrados con la `APP_KEY`").

Opcionales, con un valor por omisión que normalmente sirve:

| Variable | Para qué |
|---|---|
| `TRUSTED_PROXIES` | si pones Cloudflare (u otro proxy) delante: sus rangos de IP, para que Laravel vea las peticiones como HTTPS |
| `BACKUP_PATH`, `BACKUP_KEEP_DAYS` | dónde y cuántos días se guardan los respaldos (ver "Respaldos") |
| `SECURITY_TIMEZONE` | zona horaria de los reportes y alertas de seguridad (`America/Mexico_City`) |
| `SECURITY_LOGIN_IP_MAX_FAILURES`, `SECURITY_LOGIN_IP_DECAY_MINUTES` | límite de inicios de sesión fallidos por IP (ver "Monitoreo de seguridad") |
| `SECURITY_ALERT_MINIMUM`, `SECURITY_ALERT_MULTIPLIER` | cuándo manda alerta de intentos sospechosos |

Si cambias el `.env` sin desplegar, corre `php artisan optimize` en
`current/` para que Laravel lo vea.

## 4. Script de despliegue

En *Deployments › Deploy Script*, con las macros de *zero downtime*:

```sh
$CREATE_RELEASE()

cd $FORGE_RELEASE_DIRECTORY

$FORGE_COMPOSER install --no-dev --no-interaction --prefer-dist --optimize-autoloader

npm ci
npm run build

$FORGE_PHP artisan optimize
$FORGE_PHP artisan storage:link
$FORGE_PHP artisan migrate --force

$ACTIVATE_RELEASE()

$RESTART_QUEUES()
```

Cada despliegue se arma en una carpeta nueva de `releases/` mientras la
versión anterior sigue atendiendo; `$ACTIVATE_RELEASE()` cambia `current/` a
la nueva. El `.env` y `storage/` se comparten entre versiones.

**Las migraciones corren antes de activar**, con la versión anterior todavía
atendiendo. Casi siempre da igual (agregan tablas o columnas que el código
anterior ignora), pero una migración que cambia datos que el código anterior
lee o escribe necesita **modo mantenimiento** en ese despliegue. Agrega
`down` antes de migrar y `up` después de activar, y quítalos al terminar:

```sh
$FORGE_PHP artisan down --retry=60
$FORGE_PHP artisan migrate --force

$ACTIVATE_RELEASE()

$FORGE_PHP artisan up
```

Como `storage/` es compartido, `down` también apaga la versión que está
atendiendo: quien entre ve la página de "Volvemos en un momento" (503).

### Correo

La app manda pocos correos (restablecer contraseña, verificar correo y
alertas de seguridad), así que alcanza el plan gratis de
[Resend](https://resend.com): 3,000 al mes, máximo 100 al día.

1. En Resend, *Domains → Add domain*: `tarjetero.halivert.dev`. Un subdominio
   separa la reputación de estos correos de la de `halivert.dev`.
2. Copia en el DNS los registros que te muestra: DKIM (`resend._domainkey`),
   y el MX y el SPF del subdominio de rebotes (`send.`). El DNS de
   `halivert.dev` está en WordPress.com, donde el nombre va sin el dominio:
   `resend._domainkey.tarjetero` y `send.tarjetero`. Espera a que diga
   *Verified*. Para ver si ya están publicados, sin esperar la propagación:
   `dig +short TXT resend._domainkey.tarjetero.halivert.dev @ns1.wordpress.com`
3. DMARC: no hace falta otro. El de `halivert.dev` ya cubre sus subdominios
   (`sp=`), y uno con `p=none` en el subdominio lo debilitaría.
4. *API Keys → Create*: permiso *Sending access*, solo para ese dominio. Va
   en `MAIL_PASSWORD`; lo demás de `MAIL_*` ya viene en `.env.example`.
5. Prueba desde el servidor:

   ```sh
   php artisan tinker --execute='Mail::raw("Prueba", fn ($m) => $m->to("tu@correo.com")->subject("Prueba"));'
   ```

   `MAIL_PORT` es 2587 y no 587 porque muchos proveedores de VPS (DigitalOcean,
   por ejemplo) bloquean las conexiones salientes a los puertos de correo 25,
   465 y 587; con el 587 el envío falla con *Connection timed out*. Resend
   escucha también en 2587 (STARTTLS) y 2465 (SSL) para eso. Si cambias
   variables del `.env` sin desplegar, corre `php artisan optimize` para que
   Laravel las vea.

Se usa por SMTP a propósito, sin el paquete ni las funciones propias de
Resend: para cambiar de proveedor (por ejemplo a Amazon SES) basta cambiar
las variables `MAIL_*` y los registros DNS. Un dominio solo puede tener un registro
SPF; si un día usas dos proveedores, inclúyelos en el mismo.

## 5. Worker y scheduler

- *Queues*: conexión `redis`, cola `default`, `--tries=3`. Manda los correos
  de restablecer contraseña, los avisos de seguridad, el de confirmar un correo
  nuevo y el de borrado de cuenta, para
  que la página no espere al servidor de correo; sin worker, esos correos no
  salen.
- *Scheduler*: cada minuto, usuario `tarjetero` (el del sitio aislado), con la ruta completa (el cron
  no corre desde la carpeta del sitio; sin ella falla con *Could not open
  input file: artisan*):
  `php8.4 /home/tarjetero/tarjetero.halivert.dev/current/artisan schedule:run`
  (con `current/`, la versión activa). Corre los
  respaldos, la limpieza de eventos de seguridad viejos, las alertas y el
  borrado de las cuentas que lo pidieron hace una semana (`accounts:delete`):
  sin scheduler, esas cuentas no se borran.

## 6. Usuarios

Con `REGISTRATION=false` nadie puede registrarse solo. Las cuentas se crean
por SSH con una invitación, que no necesita correo:

```sh
cd /home/tarjetero/tarjetero.halivert.dev/current
php artisan user:invite ana@example.com "Ana" --founder
```

Muestra un enlace para compartir por donde sea. Lleva a elegir la contraseña,
vence en 7 días y sirve una vez. `--founder` marca a quienes entraron en la
beta (gratis, como se les prometió); `--again` da un enlace nuevo a alguien
ya invitado. Sirve también para tu propia cuenta.

## 7. Respaldos

El scheduler corre `php artisan db:backup` todos los días a las 4:00 (hora
del servidor): respalda la base comprimida en `BACKUP_PATH` y borra los de más
de `BACKUP_KEEP_DAYS` días. No hay nada que configurar en Forge aparte del
scheduler. Si un respaldo falla, llega un correo a `SECURITY_ALERT_EMAIL`.

El aviso de privacidad promete que lo que alguien borra desaparece de los
respaldos en máximo 30 días: no subas `BACKUP_KEEP_DAYS` sin cambiarlo
también ahí.

Los respaldos viven en el mismo servidor: si el servidor se pierde, se
pierden con él. Cópialos a otro lado de vez en cuando, por ejemplo desde tu
computadora:

```sh
rsync -av tarjetero@tarjetero.halivert.dev:/home/tarjetero/backups/ ~/Respaldos/tarjetero/
```

Para entrar como `tarjetero`, agrega tu llave SSH a ese usuario en Forge
(*Server → SSH Keys*, eligiendo el usuario).

### Respaldos cifrados

Con `BACKUP_AGE_RECIPIENT`, cada respaldo se cifra con
[age](https://age-encryption.org) y queda como `.sql.gz.age`. Se cifra con una
llave pública; la privada nunca va al servidor, así que ni quien tome el
servidor puede leer los respaldos.

En tu computadora (una vez), crea las llaves y guarda la privada en tu gestor
de contraseñas además del archivo:

```sh
age-keygen -o ~/.config/tarjetero/backup.key   # imprime la llave pública: age1...
```

En el servidor, instala age (`sudo apt install age`) y pon la llave pública en
`BACKUP_AGE_RECIPIENT`. Sin la llave privada no hay forma de recuperar un
respaldo: si la pierdes, crea otra y los respaldos anteriores dejan de servir.

Para probarlo a mano y para restaurar (prueba restaurar al menos una vez):

```sh
php artisan db:backup
# En tu computadora, después de copiarlo con rsync:
age -d -i ~/.config/tarjetero/backup.key tarjetero-AAAA-MM-DD-HHMMSS.sql.gz.age | gunzip > respaldo.sql
# Y en el servidor que lo restaura:
mysql -u tarjetero -p tarjetero < respaldo.sql
```

### Datos cifrados con la `APP_KEY`

Aparte del respaldo, la app guarda cifrados con la `APP_KEY` el nombre de las
tarjetas y de los apartados, el concepto de compras, ajustes y lo por reponer,
el límite de las tarjetas y el saldo de los apartados. Sin la `APP_KEY`, un
respaldo restaurado no sirve para esos datos: guárdala también en tu gestor de
contraseñas, nunca junto a los respaldos. Para cambiarla, pon la anterior en
`APP_PREVIOUS_KEYS` para que lo ya cifrado se siga leyendo.

### Desplegar el cifrado (una vez)

La migración `encrypt_personal_text` cifra lo que ya existe. Mientras corre,
la versión anterior leería texto cifrado y escribiría texto sin cifrar que la
nueva no podría leer, así que ese despliegue va en modo mantenimiento:

1. Instala age en el servidor y pon `BACKUP_AGE_RECIPIENT` (arriba).
2. Respalda a mano y copia el respaldo a tu computadora:
   `cd …/current && php artisan db:backup`, y luego el `rsync` de arriba.
3. Revisa que la `APP_KEY` de `.env` esté en tu gestor de contraseñas.
4. Agrega `down` y `up` al script (ver "Script de despliegue") y despliega.
5. Entra y revisa que se vean los nombres de tus tarjetas y los conceptos.
6. Quita `down` y `up` del script.

Si algo sale mal, `php artisan migrate:rollback` en `current/` descifra todo
con la misma `APP_KEY`.

## 8. Monitoreo de seguridad

Los intentos sospechosos (contraseña o código incorrectos, bloqueos, IPs
bloqueadas e intentos con correos sin cuenta) quedan en `security_events`
90 días. Los de correos sin cuenta se guardan sin usuario y sin el correo,
solo con la IP.

```sh
php artisan security:report            # últimos 7 días
php artisan security:report --days=30  # hasta 90
```

Muestra los intentos por día y las IPs con más intentos: cuántas cuentas
reales intentaron, cuántos correos sin cuenta y si desde esa IP alguien sí
entró.

**Límite por IP:** tras 30 inicios de sesión fallidos en una hora desde la
misma IP, con cualquier correo, se rechazan los siguientes (web y API)
aunque la contraseña sea correcta. Se ajusta con
`SECURITY_LOGIN_IP_MAX_FAILURES` y `SECURITY_LOGIN_IP_DECAY_MINUTES`.

**Alerta:** el scheduler revisa cada hora la hora anterior y manda un correo
a `SECURITY_ALERT_EMAIL` con los conteos y las IPs principales si tuvo al
menos 20 eventos y 5 veces el promedio por hora de la semana anterior
(`SECURITY_ALERT_MINIMUM` y `SECURITY_ALERT_MULTIPLIER`).
