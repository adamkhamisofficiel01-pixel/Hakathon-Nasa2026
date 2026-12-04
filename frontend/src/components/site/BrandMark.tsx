import { BRAND, type BrandImage } from "@/lib/brand";
import { cn } from "@/lib/utils";

/**
 * The official logo variants. The artwork has an opaque dark-forest background (no transparent version
 * exists), so each variant is shown in one of three ways:
 * - "chip": a rounded brand chip with a hairline gold ring — reads on any surface (light or dark);
 * - "blend": `mix-blend-mode: lighten`, only on dark surfaces that isolate their own background (footer,
 *   About sections): the dark artwork background takes the surface colour, the drawing stays as is;
 * - "plain": the bare image, when a parent already frames it (e.g. the hero medallion).
 */
export type BrandMode = "chip" | "blend" | "plain";

function modeClass(mode: BrandMode, radius: string) {
  if (mode === "blend") return "brand-blend";
  if (mode === "chip") return cn("brand-chip", radius);
  return "";
}

function BrandImg({
  image,
  alt,
  className,
  eager = false,
}: {
  image: BrandImage;
  alt: string;
  className?: string;
  eager?: boolean;
}) {
  return (
    <img
      src={image.src}
      alt={alt}
      width={image.width}
      height={image.height}
      decoding="async"
      loading={eager ? "eager" : "lazy"}
      className={className}
    />
  );
}

/** Navigation: emblem + TERRA SCOPE on one line, as a chip that reads on dark and light pages. */
export function BrandLockup({ className }: { className?: string }) {
  return (
    <BrandImg
      image={BRAND.lockup}
      alt={BRAND.name}
      eager
      className={cn("brand-chip h-11 w-auto rounded-xl sm:h-12", className)}
    />
  );
}

/** Square emblem (globe, leaves, satellite). Decorative: the name is always given next to it. */
export function BrandEmblem({
  className,
  mode = "chip",
}: {
  className?: string;
  mode?: BrandMode;
}) {
  return (
    <BrandImg
      image={BRAND.emblem}
      alt=""
      className={cn(modeClass(mode, "rounded-3xl"), className)}
    />
  );
}

/** TERRA SCOPE + tagline. */
export function BrandWordmark({
  className,
  mode = "chip",
}: {
  className?: string;
  mode?: BrandMode;
}) {
  return (
    <BrandImg
      image={BRAND.wordmark}
      alt={BRAND.name}
      className={cn(modeClass(mode, "rounded-2xl"), className)}
    />
  );
}

/** The complete approved logo, where its 1408 × 1136 proportions fit. */
export function BrandLogoOfficial({
  className,
  mode = "chip",
}: {
  className?: string;
  mode?: BrandMode;
}) {
  return (
    <BrandImg
      image={BRAND.official}
      alt={`${BRAND.name} — ${BRAND.tagline}`}
      className={cn(modeClass(mode, "rounded-[2rem]"), className)}
    />
  );
}
