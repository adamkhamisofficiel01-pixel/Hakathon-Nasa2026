/**
 * Official TERRA SCOPE brand assets (approved logo, 2026-11-15).
 *
 * `terrascope-logo-official.jpg` is the approved artwork, kept byte-for-byte unchanged (1408 × 1136, dark
 * forest background #011D0E). Every other file is an exact crop / resample of it (no redrawing, no
 * recolouring), made once with the system image library: emblem, horizontal lockup, wordmark, favicons.
 *
 * Why local files and not lovable-assets pointers (AGENTS.md): pointers are created by uploading through the
 * Lovable editor, which is not possible from the repository. These files are small (< 300 kB each, far below
 * the 10 MB limit), live in src/assets (never public/) and are bundled by Vite, so they work locally and on
 * any host. To move them to Lovable assets later, upload them in Lovable and change only this module.
 */
import emblem from "@/assets/brand/terrascope-emblem.png";
import icon180 from "@/assets/brand/terrascope-icon-180.png";
import icon32 from "@/assets/brand/terrascope-icon-32.png";
import lockup from "@/assets/brand/terrascope-lockup.png";
import official from "@/assets/brand/terrascope-logo-official.jpg";
import wordmark from "@/assets/brand/terrascope-wordmark.png";

export interface BrandImage {
  src: string;
  width: number;
  height: number;
}

export const BRAND = {
  name: "TERRA SCOPE",
  tagline: "Observe · Analyze · Act",
  /** Background colour of the artwork, for surfaces the logo sits on. */
  background: "#011D0E",
  /** Complete approved logo (emblem, wordmark, tagline). */
  official: { src: official, width: 1408, height: 1136 },
  /** Globe, leaves, satellite and orbit, square. */
  emblem: { src: emblem, width: 512, height: 512 },
  /** Emblem + TERRA SCOPE on one line, for the navigation. */
  lockup: { src: lockup, width: 932, height: 240 },
  /** TERRA SCOPE + tagline, for the footer. */
  wordmark: { src: wordmark, width: 800, height: 268 },
  icons: { png32: icon32, appleTouch: icon180 },
} as const satisfies Record<string, unknown>;
