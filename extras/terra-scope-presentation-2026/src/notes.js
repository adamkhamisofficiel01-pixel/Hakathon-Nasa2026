/** Presenter window: follows the slides through a BroadcastChannel and can drive them. */
import "@fontsource-variable/manrope";
import "@fontsource/jetbrains-mono/400.css";
import "./notes.css";

const ch = new BroadcastChannel("terrascope-presentation");
const $ = (id) => document.getElementById(id);
let deck = [];
let index = 0;
let started = Date.now();

function render() {
  const s = deck[index];
  if (!s) return;
  $("n-index").textContent = String(s.n);
  $("n-title").textContent = s.title;
  $("n-budget").textContent = s.time;
  $("n-notes").innerHTML = s.notes;
  const next = deck[index + 1];
  $("n-next").textContent = next ? `${next.n}. ${next.title}` : "Fin — questions du jury";
}

ch.addEventListener("message", (e) => {
  const m = e.data;
  if (m?.type === "deck") {
    deck = m.slides;
    index = Math.max(0, m.index);
    render();
  }
  if (m?.type === "slide") {
    index = m.index;
    render();
  }
});
ch.postMessage({ type: "hello" });

const go = (delta) => {
  if (!deck.length) return;
  index = Math.max(0, Math.min(deck.length - 1, index + delta));
  ch.postMessage({ type: "go", index });
  render();
};
document.querySelectorAll("[data-go]").forEach((b) => b.addEventListener("click", () => go(Number(b.dataset.go))));
window.addEventListener("keydown", (e) => {
  if (["ArrowRight", "ArrowDown", "PageDown", " "].includes(e.key)) {
    e.preventDefault();
    go(1);
  }
  if (["ArrowLeft", "ArrowUp", "PageUp"].includes(e.key)) {
    e.preventDefault();
    go(-1);
  }
});

$("n-reset").addEventListener("click", () => {
  started = Date.now();
});
setInterval(() => {
  const s = Math.floor((Date.now() - started) / 1000);
  $("n-clock").textContent = `${String(Math.floor(s / 60)).padStart(2, "0")}:${String(s % 60).padStart(2, "0")}`;
}, 500);
