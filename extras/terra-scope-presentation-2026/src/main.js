/**
 * Presentation engine: a fixed 1920 × 1080 stage scaled to the window, 8 slides, keyboard / clicker / button
 * navigation, fullscreen, presenter notes in a second window (synchronised), and the shared 3D Earth for the
 * slides that declare a data-scene. Works offline once built.
 */
import "@fontsource-variable/manrope";
import "@fontsource/jetbrains-mono/400.css";
import "@fontsource/jetbrains-mono/500.css";
import "./styles.css";

import { createGlobe } from "./globe.js";

const stage = document.getElementById("stage");
const slides = [...document.querySelectorAll(".slide")];
const hudIndex = document.querySelector(".hud-index");
const progress = document.querySelector(".progress span");
const reducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
if (reducedMotion) document.documentElement.classList.add("reduced-motion");

// ------------------------------------------------------------------ scale the 16:9 stage
function fit() {
  const s = Math.min(window.innerWidth / 1920, window.innerHeight / 1080);
  stage.style.transform = `translate(-50%, -50%) scale(${s})`;
}
window.addEventListener("resize", fit);
fit();

// ------------------------------------------------------------------ 3D Earth (static fallback without WebGL)
const canvas = document.getElementById("globe");
let globe = null;
try {
  globe = createGlobe(canvas, { reducedMotion });
} catch (e) {
  console.warn("WebGL indisponible, image fixe utilisée.", e);
}
if (!globe) document.documentElement.classList.add("no-webgl");

// ------------------------------------------------------------------ slide-level animations (carousels)
const timers = [];
function clearTimers() {
  while (timers.length) clearInterval(timers.pop());
}

function cycle(items, onShow, ms) {
  let i = 0;
  onShow(0);
  if (reducedMotion) return;
  timers.push(
    setInterval(() => {
      i = (i + 1) % items;
      onShow(i);
    }, ms),
  );
}

const SLIDE_SETUP = {
  /** Youssef: steps highlight with the matching real screen. */
  "Youssef, agriculteur"(slide) {
    const shots = [...slide.querySelectorAll(".jshot")];
    const steps = [...slide.querySelectorAll(".journey-steps li")];
    cycle(
      shots.length,
      (i) => {
        shots.forEach((s, k) => s.classList.toggle("is-on", k === i));
        steps.forEach((s) => s.classList.toggle("is-on", Number(s.dataset.step) === i));
      },
      3800,
    );
  },
  /** In action: the device cycles through the five real screens; a tab click pins one. */
  "TERRA SCOPE en action"(slide) {
    const screens = [...slide.querySelectorAll(".ascreen")];
    const tabs = [...slide.querySelectorAll(".action-tabs li")];
    const show = (i) => {
      screens.forEach((s, k) => s.classList.toggle("is-on", k === i));
      tabs.forEach((t, k) => t.classList.toggle("is-on", k === i));
    };
    tabs.forEach((t, k) =>
      t.addEventListener("click", () => {
        clearTimers();
        show(k);
      }),
    );
    cycle(screens.length, show, 4600);
  },
};

// ------------------------------------------------------------------ navigation
let current = -1;
const channel = "BroadcastChannel" in window ? new BroadcastChannel("terrascope-presentation") : null;

function go(index, { fromRemote = false } = {}) {
  const next = Math.max(0, Math.min(slides.length - 1, index));
  if (next === current) return;
  const prev = slides[current];
  current = next;
  const slide = slides[current];

  prev?.classList.remove("is-active");
  // Restart the slide's reveal animations each time it is shown.
  slide.classList.remove("is-active");
  void slide.offsetWidth;
  slide.classList.add("is-active");
  stage.dataset.theme = [...slide.classList].find((c) => c.startsWith("theme-")) ?? "";

  clearTimers();
  SLIDE_SETUP[slide.dataset.title]?.(slide);

  const scene = slide.dataset.scene;
  stage.classList.toggle("show-globe", Boolean(scene));
  if (globe) {
    if (scene) globe.play(scene);
    else setTimeout(() => current === next && !slides[current].dataset.scene && globe.stop(), 900);
  }

  hudIndex.textContent = String(current + 1);
  progress.style.width = `${((current + 1) / slides.length) * 100}%`;
  if (location.hash !== `#${current + 1}`) history.replaceState(null, "", `#${current + 1}`);
  if (!fromRemote) channel?.postMessage({ type: "slide", index: current });
}

const nextSlide = () => go(current + 1);
const prevSlide = () => go(current - 1);

window.addEventListener("keydown", (e) => {
  if (e.altKey || e.ctrlKey || e.metaKey) return;
  switch (e.key) {
    case "ArrowRight":
    case "ArrowDown":
    case "PageDown":
    case " ":
    case "Enter":
      e.preventDefault();
      nextSlide();
      break;
    case "ArrowLeft":
    case "ArrowUp":
    case "PageUp":
    case "Backspace":
      e.preventDefault();
      prevSlide();
      break;
    case "Home":
      go(0);
      break;
    case "End":
      go(slides.length - 1);
      break;
    case "f":
    case "F":
      toggleFullscreen();
      break;
    case "n":
    case "N":
      openNotes();
      break;
    default:
      if (/^[1-8]$/.test(e.key)) go(Number(e.key) - 1);
  }
});

function toggleFullscreen() {
  if (document.fullscreenElement) document.exitFullscreen();
  else document.documentElement.requestFullscreen?.().catch(() => {});
}

function openNotes() {
  window.open("./notes.html", "terrascope-notes", "width=1100,height=760");
}

document.querySelector(".hud").addEventListener("click", (e) => {
  const action = e.target.closest("button")?.dataset.action;
  if (action === "prev") prevSlide();
  if (action === "next") nextSlide();
  if (action === "fullscreen") toggleFullscreen();
  if (action === "notes") openNotes();
});

// Hide the cursor and the controls while presenting.
let idle;
function wake() {
  document.body.classList.remove("idle");
  clearTimeout(idle);
  idle = setTimeout(() => document.body.classList.add("idle"), 2500);
}
window.addEventListener("mousemove", wake);
wake();

// Presenter window: share the notes and follow its navigation.
channel?.addEventListener("message", (e) => {
  const m = e.data;
  if (m?.type === "hello") channel.postMessage({ type: "deck", slides: deckInfo(), index: current });
  if (m?.type === "go") go(m.index, { fromRemote: false });
});
function deckInfo() {
  return slides.map((s, i) => ({
    n: i + 1,
    title: s.dataset.title,
    time: s.dataset.time,
    notes: s.querySelector("template.notes")?.innerHTML ?? "",
  }));
}

// ------------------------------------------------------------------ start (after the textures, to avoid a blank Earth)
const start = Number.parseInt(location.hash.slice(1), 10);
const begin = () => {
  document.documentElement.classList.add("ready");
  go(Number.isFinite(start) ? start - 1 : 0);
};
if (globe) Promise.race([globe.ready(), new Promise((r) => setTimeout(r, 6000))]).then(begin);
else begin();

// For automated checks and the PDF export.
window.__deck = { go, count: slides.length, get index() { return current; } };
