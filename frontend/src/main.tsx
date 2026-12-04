import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import { RouterProvider } from "@tanstack/react-router";

import "./styles.css";
import { I18nProvider } from "./lib/i18n";
import { getRouter } from "./router";

const router = getRouter();

// I18nProvider sits above the router so the 404 and error screens (rendered by the root route) can translate too.
createRoot(document.getElementById("root")!).render(
  <StrictMode>
    <I18nProvider>
      <RouterProvider router={router} />
    </I18nProvider>
  </StrictMode>,
);
