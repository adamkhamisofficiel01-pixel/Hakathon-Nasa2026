# TERRA SCOPE — React interface (inside the Laravel project)

This folder holds the **sources of the React web interface**. It lives inside the Laravel project (`../`) and is built
into Laravel's `public/` folder, so a single `php artisan serve` serves the interface and the API.

```sh
npm install              # first time (an .npmrc enables legacy-peer-deps; bun install also works)
npm run dev              # http://localhost:8080 with hot reload; /api is proxied to http://127.0.0.1:8000
npm run build            # writes ../public/app.html, ../public/assets/*, ../public/data/*
npm test                 # 90 tests (Vitest)
npm run typecheck
```

Stack: React 19, Vite, TanStack Router (file routes in `src/routes`, generated `src/routeTree.gen.ts`), TanStack
Query, Tailwind 4, Radix/shadcn. Single-page app: the server never renders React; Laravel returns `public/app.html`
for every page route (see `routes/spa.php`). The API client uses the same origin (`/api/v1`) — set `VITE_API_URL`
only to target an API on another domain (`.env.example`).

> Converted from TanStack Start (server rendering on Cloudflare) to a plain Vite single-page app so it can be served
> by Laravel from one folder. The previous Lovable project file is not part of this folder.

---

# Screenshot Match

Implement exactly the screenshot and nothing else

This project was built with [Lovable](https://lovable.dev).

## Build with Lovable

Continue developing this project in the [Lovable editor](https://lovable.dev/projects/1018bf68-ef22-45a3-a8f1-0f9a294c9dac).

- **Ship faster**: describe what you want to build and Lovable handles the code.
- **Stay in sync**: every change made in Lovable is committed straight to this repository.
- **Full ownership**: this code is yours. Push to `main` on GitHub and your changes sync back into Lovable, ready for your next prompt.

## Development

Prefer working locally? You need Node.js and npm — [install with nvm](https://github.com/nvm-sh/nvm#installing-and-updating).

```sh
git clone <this-repository-url>
cd <repository-name>
npm i
npm run dev
```
