# Déployer TERRA SCOPE (Vercel, Render, Railway…)

## Pourquoi Vercel n'a déployé que le fichier .pptx

* **Vercel ne fait pas tourner PHP/Laravel.** C'est un hébergeur de sites statiques et de fonctions Node/Python/Go.
  Le backend de ce projet (Laravel, PHP 8.4, base SQLite) ne peut donc pas y fonctionner correctement.
* Quand Vercel reçoit le dossier à la racine, il ne trouve ni framework connu ni `index.html` : il ne publie que des
  fichiers statiques. Le `.pptx` (dossier `extras/`) était le seul fichier qu'il pouvait servir tel quel.
* Si le dépôt passe par GitHub, `.gitignore` ne transmet pas non plus : `public/app.html`, `public/assets/` (interface
  compilée) et `database/database.sqlite` (la base, ignorée par `database/.gitignore`).

À vérifier dans Vercel : *Settings → General → Root Directory / Framework Preset / Output Directory*.

## Option 1 (la plus simple) : tout sur un hébergeur compatible PHP, une seule adresse

Le `Dockerfile` à la racine construit l'interface React, installe Laravel (PHP 8.4) et lance le site. Il fonctionne sur
**Render**, **Railway**, **Fly.io** ou tout hébergeur Docker.

1. Mettez le dossier sur GitHub **en incluant la base** (elle est ignorée par défaut) :
   ```sh
   git add -f database/database.sqlite
   git add . && git commit -m "TERRA SCOPE" && git push
   ```
   (18 Mo, sous la limite de GitHub. Le dossier `extras/` est exclu de l'image par `.dockerignore`.)
2. Générez la clé de l'application : `php artisan key:generate --show` (copiez la valeur `base64:...`).
3. **Render** : *New → Blueprint*, choisissez le dépôt (le fichier `render.yaml` est lu). Renseignez `APP_KEY` et
   `APP_URL` (l'adresse `https://….onrender.com` donnée par Render). Déployez.
   **Railway / Fly.io** : créez un service depuis le dépôt (Dockerfile détecté) et ajoutez les mêmes variables.
4. Ouvrez l'adresse : l'interface React s'affiche sur `/`, l'API sur `/api/v1/*`, l'ancienne interface sur `/legacy`.

Notes : l'offre gratuite de Render s'endort après quelques minutes d'inactivité (premier chargement lent). La base est
dans l'image : elle est lue sans problème, mais les écritures (resynchronisation NASA) sont perdues à chaque
redéploiement. Pour un usage durable : disque persistant ou base PostgreSQL (Supabase).

## Option 2 : l'interface sur Vercel, le backend ailleurs

1. Déployez le backend comme dans l'option 1 (Render, par exemple). Ajoutez la variable
   `CORS_ALLOWED_ORIGINS=https://VOTRE-SITE.vercel.app` pour autoriser l'interface à appeler l'API.
2. Dans Vercel : *Add New → Project*, choisissez le dépôt, puis **Root Directory = `frontend`**.
   Le fichier `frontend/vercel.json` règle le reste (build `npm run build`, dossier `dist`, redirection des pages vers
   `index.html`).
3. Ajoutez la variable d'environnement Vercel `VITE_API_URL=https://terra-scope.onrender.com` (adresse du backend, en
   `https`, sans `/` final), puis déployez.
4. Chaque modification de `VITE_API_URL` demande un nouveau déploiement (la valeur est écrite au moment du build).

L'ancienne interface (`/legacy`) n'existe que sur le backend (Option 1 ou adresse Render).

## Ce qui ne marchera pas sur Vercel

Déployer **tout le dossier** (Laravel inclus) sur Vercel : aucun PHP officiel, système de fichiers en lecture seule
(SQLite impossible en écriture) et le projet exige PHP 8.4. À éviter.
