import { resolve } from "node:path";
import { defineConfig } from "vite";

// Relative paths so dist/ works from any folder; two pages: the slides and the presenter view.
export default defineConfig({
  base: "./",
  build: {
    outDir: "dist",
    assetsInlineLimit: 0,
    chunkSizeWarningLimit: 1200,
    rollupOptions: {
      input: {
        main: resolve(import.meta.dirname, "index.html"),
        notes: resolve(import.meta.dirname, "notes.html"),
      },
    },
  },
});
