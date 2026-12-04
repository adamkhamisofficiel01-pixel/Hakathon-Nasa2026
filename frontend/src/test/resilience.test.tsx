import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";

import { RequireMeta } from "@/components/agri/RequireMeta";
import { MESSAGES } from "@/lib/i18n";

describe("pages when the TERRA SCOPE API is unreachable", () => {
  afterEach(() => vi.unstubAllGlobals());

  it("show the offline message and a retry button instead of loading forever", async () => {
    vi.stubGlobal("fetch", vi.fn().mockRejectedValue(new TypeError("Failed to fetch")));
    // The real hook retries once on network errors; let it run without delay.
    const qc = new QueryClient({ defaultOptions: { queries: { retryDelay: 0 } } });

    render(
      <QueryClientProvider client={qc}>
        <RequireMeta>
          <p>content</p>
        </RequireMeta>
      </QueryClientProvider>,
    );

    expect(await screen.findByRole("alert")).toHaveTextContent(MESSAGES.fr.agri.offline);
    expect(screen.getByRole("button", { name: MESSAGES.fr.agri.retry })).toBeInTheDocument();
    expect(screen.queryByText("content")).not.toBeInTheDocument();
  });
});
