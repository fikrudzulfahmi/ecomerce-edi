# Deploy

Auto-deploy memakai GitHub Actions, bukan webhook di hosting:

| Workflow | Cakupan |
| --- | --- |
| `.github/workflows/deploy-api.yml` | push ke `main` yang menyentuh `backend/**` → SSH ke hosting: `git pull`, `composer install`, `artisan migrate --force`, cache |
| `.github/workflows/deploy-spa.yml` | build frontend → upload aset |

Secret yang dibutuhkan (Settings → Secrets and variables → Actions):
`SSH_HOST`, `SSH_USER`, `SSH_KEY`, `SSH_PORT`, `DEPLOY_PATH`.

`.env` di hosting tidak dikelola workflow — variabel baru (mis. `KOMERCE_*`) harus ditambahkan manual di `backend/.env`.
