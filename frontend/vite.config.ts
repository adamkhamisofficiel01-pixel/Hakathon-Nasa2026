import { defineConfig, loadEnv, type Plugin } from "vite";
import react from "@vitejs/plugin-react";
import tailwindcss from "@tailwindcss/vite";
import tsconfigPaths from "vite-tsconfig-paths";
import { tanstackRouter } from "@tanstack/router-plugin/vite";
import { renameSync, existsSync } from "node:fs";
import { resolve } from "node:path";

/**
 * TERRA SCOPE: React SPA living inside the Laravel project.
 *
 *   npm run build  ->  writes into ../public (Laravel's public folder):
 *                      public/app.html (the SPA shell, served by Laravel for every page route)
 *                      public/assets/* (hashed JS/CSS/images)
 *                      public/data/*   (GeoJSON from frontend/public)
 *   npm run dev    ->  Vite dev server on :8080 with hot reload; /api is proxied to `php artisan serve` (:8000),
 *                      so no CORS and no VITE_API_URL are needed.
 */
const LARAVEL_PUBLIC = resolve(__dirname, "../public");

/**
 * On Vercel the interface is deployed ALONE (Root Directory = frontend): Vercel sets VERCEL=1 during the build, and the
 * output must stay inside the project, so it goes to frontend/dist with a normal index.html. Everywhere else the
 * build goes into Laravel's public folder (single-folder setup).
 */
const STANDALONE = Boolean(process.env["VERCEL"]) || process.env["BUILD_STANDALONE"] === "1";

/** Laravel keeps public/index.php: the SPA shell is renamed app.html so it never shadows it. */
function renameShell(): Plugin {
  return {
    name: "terra-scope-rename-shell",
    apply: "build",
    closeBundle() {
      if (STANDALONE) return;
      const from = resolve(LARAVEL_PUBLIC, "index.html");
      if (existsSync(from)) renameSync(from, resolve(LARAVEL_PUBLIC, "app.html"));
    },
  };
}

export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, __dirname, "");
  return {
    plugins: [
      tanstackRouter({ target: "react", autoCodeSplitting: true }),
      react(),
      tailwindcss(),
      tsconfigPaths(),
      ...(STANDALONE ? [] : [renameShell()]),
    ],
    build: {
      outDir: STANDALONE ? resolve(__dirname, "dist") : LARAVEL_PUBLIC,
      emptyOutDir: STANDALONE, // never wipe Laravel's public folder (index.php, .htaccess…); dist/ is safe to empty
      sourcemap: false,
    },
    server: {
      host: true,
      port: 8080,
      strictPort: true,
      proxy: {
        "/api": { target: env["VITE_DEV_API_PROXY"] || "http://127.0.0.1:8000", changeOrigin: true },
      },
    },
  };
});
