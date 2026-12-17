# Deploy automático a producción

Cada push a `main` dispara el workflow `.github/workflows/deploy.yml` (pestaña **Actions** del repo):

1. **Validar**: `php -l` con PHP 7.4 de todos los `.php` del repo. Si hay un error de sintaxis, no se despliega nada.
2. **Subir** por SSH con `rsync` (sin `--delete`), a los dos lugares del servidor:
   - el código → `TurnosImage/` (`DEPLOY_PATH`);
   - el contenido de `public/` → `public_html/` (`PUBLIC_PATH`), que es la raíz web.

   En el servidor se conservan `.env`, `vendor/`, `storage/`, las imágenes subidas y los otros sitios de
   `public_html`. Nunca se suben `index.php` (los de producción apuntan a `../TurnosImage`), `.env`, dumps
   (`*.sql`), `public/images/recetas/`, `tests/`, `md/` ni archivos internos.
3. **Avisa** si cambió `composer.lock` (composer no se corre solo; ver abajo).
4. **Limpiar cachés**: `config:clear`, `route:clear`, `view:clear`.
5. **Verificar**: la home y `/seleccionar_especialidad` tienen que responder 200 con contenido (una página en blanco
   falla), y el preflight de `/api/salud360/auth/login` tiene que dar 204.

## Estructura del servidor (Hostinger)

```
/home/u895805914/domains/turnosonlinebb.com/
├── TurnosImage/     ← Laravel (app, config, routes, resources, vendor, storage, .env)
└── public_html/     ← raíz web: index.php (→ ../TurnosImage), css, js, images (+ otros sitios: atlas, padel, socios…)
```

También se puede volver a desplegar a mano: Actions → "Deploy a producción" → **Run workflow**.

## Lo que NO hace (sigue siendo manual)

- **SQL / migraciones**: correrlas en prod antes de pushear el código que las necesita.
- **`.env` de producción**: editarlo a mano en el servidor. Sin espacios en los valores (un valor con espacios deja
  el sitio en blanco).
- **composer**: si cambia `composer.lock`, el deploy avisa y hay que correr en el servidor
  `cd ~/domains/turnosonlinebb.com/TurnosImage && composer install --no-interaction` (revisar antes qué cambia).
- **Borrar archivos**: si se borra un archivo del repo, en el servidor queda; borrarlo a mano si molesta.

## Configuración (una sola vez)

### 1. Clave SSH para GitHub

En tu Mac:

```bash
ssh-keygen -t ed25519 -C "github-deploy-turnosonlinebb" -f ~/.ssh/turnosonlinebb_deploy -N ""
cat ~/.ssh/turnosonlinebb_deploy.pub   # la pública: va a Hostinger
cat ~/.ssh/turnosonlinebb_deploy       # la privada: va al secreto SSH_PRIVATE_KEY de GitHub
```

### 2. Hostinger

hPanel → Avanzado → **Acceso SSH**:
- Activar SSH y anotar **IP**, **puerto** (suele ser `65002`) y **usuario** (`u895805914`).
- En "Claves SSH" agregar el contenido de `turnosonlinebb_deploy.pub`.

Probar desde la Mac:

```bash
ssh -i ~/.ssh/turnosonlinebb_deploy -p 65002 u895805914@<IP>
php -v                                   # tiene que ser 7.4; si no, buscar el binario 7.4:
ls /opt/alt/php74/usr/bin/php 2>/dev/null
command -v composer
```

### 3. Secretos en GitHub

Repo → Settings → **Environments** → crear `production` → *Environment secrets*:

| Secreto | Valor |
|---|---|
| `SSH_PRIVATE_KEY` | contenido completo de `~/.ssh/turnosonlinebb_deploy` |
| `SSH_HOST` | `195.179.239.54` |
| `SSH_PORT` | `65002` |
| `SSH_USER` | `u895805914` |
| `DEPLOY_PATH` | `/home/u895805914/domains/turnosonlinebb.com/TurnosImage` |
| `PUBLIC_PATH` | `/home/u895805914/domains/turnosonlinebb.com/public_html` |
| `PHP_BIN` | opcional: `/opt/alt/php74/usr/bin/php` (hoy `php` ya es 7.4.33; fijarlo evita sorpresas si Hostinger cambia el default) |
| `SITE_URL` | opcional: por defecto `https://turnosonlinebb.com` |

Opcional: en el environment `production` se puede activar *Required reviewers* para que cada deploy espere una
aprobación antes de subir.

## Si un deploy rompe producción

1. En GitHub: `git revert <commit>` y push a `main` → se despliega la versión anterior.
2. Si el sitio quedó en blanco: revisar `storage/logs/laravel.log` y el `.env` del servidor.
