/**
 * The presentation's Earth: NASA Blue Marble (April 2004, topography + bathymetry) lit by a fixed sun, NASA Black
 * Marble 2012 city lights on the night side, a thin atmosphere, a 60 px/degree Blue Marble patch over Morocco for
 * the close-ups, the TERRA SCOPE boundaries of Morocco (same geoBoundaries files as the application) and the
 * 22 reference cities coloured by their measured warming (TERRA SCOPE analysis of NASA POWER, 1981–2025).
 * One renderer, rendering only while a 3D slide is visible.
 */
import * as THREE from "three";

import countryGeo from "./data/morocco-country.json";
import regionsGeo from "./data/morocco-regions.json";
import trends from "./data/city-trends.json";

const D2R = Math.PI / 180;
const BRAND = {
  gold: new THREE.Color("#D6B05A"),
  ivory: new THREE.Color("#F6F4EA"),
  leaf: new THREE.Color("#91C94C"),
};

/** Latitude/longitude (degrees) to a point on a sphere of radius r (y up, Greenwich facing +x). */
export function latLon(lat, lon, r = 1) {
  const phi = (90 - lat) * D2R;
  const theta = (lon + 180) * D2R;
  return new THREE.Vector3(-r * Math.sin(phi) * Math.cos(theta), r * Math.cos(phi), r * Math.sin(phi) * Math.sin(theta));
}

/** A lat/lon grid mesh with equirectangular UVs over [lon0, lon1] × [lat0, lat1]. */
function gridGeometry(lon0, lon1, lat0, lat1, segLon, segLat, r) {
  const pos = [];
  const uv = [];
  const nrm = [];
  const idx = [];
  for (let j = 0; j <= segLat; j++) {
    const lat = lat1 - ((lat1 - lat0) * j) / segLat;
    for (let i = 0; i <= segLon; i++) {
      const lon = lon0 + ((lon1 - lon0) * i) / segLon;
      const p = latLon(lat, lon, r);
      pos.push(p.x, p.y, p.z);
      const n = p.clone().normalize();
      nrm.push(n.x, n.y, n.z);
      uv.push((lon - lon0) / (lon1 - lon0), (lat - lat0) / (lat1 - lat0));
    }
  }
  for (let j = 0; j < segLat; j++) {
    for (let i = 0; i < segLon; i++) {
      const a = j * (segLon + 1) + i;
      const b = a + segLon + 1;
      idx.push(a, b, a + 1, b, b + 1, a + 1);
    }
  }
  const g = new THREE.BufferGeometry();
  g.setAttribute("position", new THREE.Float32BufferAttribute(pos, 3));
  g.setAttribute("normal", new THREE.Float32BufferAttribute(nrm, 3));
  g.setAttribute("uv", new THREE.Float32BufferAttribute(uv, 2));
  g.setIndex(idx);
  return g;
}

const EARTH_VERT = /* glsl */ `
  varying vec2 vUv;
  varying vec3 vN;
  varying vec3 vW;
  void main() {
    vUv = uv;
    vN = normalize(mat3(modelMatrix) * normal);
    vW = (modelMatrix * vec4(position, 1.0)).xyz;
    gl_Position = projectionMatrix * viewMatrix * vec4(vW, 1.0);
  }
`;

const EARTH_FRAG = /* glsl */ `
  uniform sampler2D dayMap;
  uniform sampler2D nightMap;
  uniform vec3 sunDir;
  uniform float useNight;
  uniform float feather;   // > 0: Morocco patch, fade its edges into the globe
  uniform float opacity;
  varying vec2 vUv;
  varying vec3 vN;
  varying vec3 vW;
  void main() {
    vec3 n = normalize(vN);
    float d = dot(n, sunDir);
    float dayMix = smoothstep(-0.10, 0.22, d);
    vec3 day = texture2D(dayMap, vUv).rgb;
    vec3 lit = day * (0.10 + 1.05 * clamp(d * 0.9 + 0.12, 0.0, 1.0));
    vec3 lights = useNight > 0.5 ? texture2D(nightMap, vUv).rgb : vec3(0.0);
    vec3 night = lights * vec3(1.0, 0.78, 0.48) * 0.9 + day * 0.012;
    vec3 col = mix(night, lit, dayMix);
    // Thin atmospheric scattering on the lit limb
    vec3 v = normalize(cameraPosition - vW);
    float rim = pow(1.0 - max(dot(n, v), 0.0), 2.6);
    col += vec3(0.42, 0.62, 1.0) * rim * 0.42 * smoothstep(-0.25, 0.45, d);
    float a = opacity;
    if (feather > 0.0) {
      vec2 e = min(vUv, 1.0 - vUv);
      a *= smoothstep(0.0, feather, min(e.x, e.y));
    }
    gl_FragColor = vec4(col, a);
    #include <colorspace_fragment>
  }
`;

const ATMO_VERT = /* glsl */ `
  varying vec3 vN;
  varying vec3 vW;
  void main() {
    vN = normalize(mat3(modelMatrix) * normal);
    vW = (modelMatrix * vec4(position, 1.0)).xyz;
    gl_Position = projectionMatrix * viewMatrix * vec4(vW, 1.0);
  }
`;
const ATMO_FRAG = /* glsl */ `
  uniform vec3 sunDir;
  uniform float opacity;
  varying vec3 vN;
  varying vec3 vW;
  void main() {
    vec3 v = normalize(cameraPosition - vW);
    float edge = 1.0 - abs(dot(normalize(vN), v));
    float glow = pow(edge, 7.0);
    float lit = smoothstep(-0.35, 0.5, dot(normalize(vN), sunDir));
    gl_FragColor = vec4(vec3(0.45, 0.66, 1.0) * glow * (0.25 + 0.9 * lit), glow * opacity);
    #include <colorspace_fragment>
  }
`;

/** Boundary rings of a GeoJSON collection as line segments slightly above the surface. */
function boundaryLines(geo, r, color, opacity) {
  const pts = [];
  const ring = (coords) => {
    for (let i = 0; i < coords.length - 1; i++) {
      const a = latLon(coords[i][1], coords[i][0], r);
      const b = latLon(coords[i + 1][1], coords[i + 1][0], r);
      pts.push(a.x, a.y, a.z, b.x, b.y, b.z);
    }
  };
  for (const f of geo.features) {
    const g = f.geometry;
    if (!g) continue;
    const polys = g.type === "Polygon" ? [g.coordinates] : g.type === "MultiPolygon" ? g.coordinates : [];
    for (const poly of polys) for (const rng of poly) ring(rng);
  }
  const geom = new THREE.BufferGeometry();
  geom.setAttribute("position", new THREE.Float32BufferAttribute(pts, 3));
  const mat = new THREE.LineBasicMaterial({ color, transparent: true, opacity, depthWrite: false });
  const lines = new THREE.LineSegments(geom, mat);
  lines.userData.count = pts.length / 3;
  return lines;
}

const ease = (t) => (t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2);
const lerp = (a, b, t) => a + (b - a) * t;

export function createGlobe(canvas, { reducedMotion = false } = {}) {
  let renderer;
  try {
    renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true, powerPreference: "high-performance" });
  } catch (e) {
    return null;
  }
  if (!renderer.getContext()) return null;
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 1.75));
  renderer.outputColorSpace = THREE.SRGBColorSpace;
  renderer.setClearColor(0x000000, 0);

  const scene = new THREE.Scene();
  const camera = new THREE.PerspectiveCamera(32, 16 / 9, 0.01, 100);

  // Sun west of Morocco: late-afternoon light over North Africa, night over Asia.
  const sunDir = latLon(14, -48, 1).normalize();

  const loader = new THREE.TextureLoader();
  const tex = (url) => {
    const t = loader.load(url);
    t.colorSpace = THREE.SRGBColorSpace;
    t.anisotropy = Math.min(8, renderer.capabilities.getMaxAnisotropy());
    return t;
  };
  const base = import.meta.env.BASE_URL;
  const dayMap = tex(`${base}textures/earth-bmng-april-5400.jpg`);
  const nightMap = tex(`${base}textures/earth-night-2012-3600.jpg`);
  const patchMap = tex(`${base}textures/morocco-bmng-april-60ppd.jpg`);

  const earthUniforms = {
    dayMap: { value: dayMap },
    nightMap: { value: nightMap },
    sunDir: { value: sunDir },
    useNight: { value: 1 },
    feather: { value: 0 },
    opacity: { value: 1 },
  };
  const earth = new THREE.Mesh(
    gridGeometry(-180, 180, -90, 90, 256, 128, 1),
    new THREE.ShaderMaterial({ uniforms: earthUniforms, vertexShader: EARTH_VERT, fragmentShader: EARTH_FRAG }),
  );
  scene.add(earth);

  // High-resolution Blue Marble over Morocco (lon −20…5, lat 18…40), feathered into the globe.
  const patch = new THREE.Mesh(
    gridGeometry(-20, 5, 18, 40, 100, 88, 1.0006),
    new THREE.ShaderMaterial({
      uniforms: {
        dayMap: { value: patchMap },
        nightMap: { value: nightMap },
        sunDir: { value: sunDir },
        useNight: { value: 0 },
        feather: { value: 0.08 },
        opacity: { value: 1 },
      },
      vertexShader: EARTH_VERT,
      fragmentShader: EARTH_FRAG,
      transparent: true,
      depthWrite: false,
    }),
  );
  scene.add(patch);

  const atmoUniforms = { sunDir: { value: sunDir }, opacity: { value: 0.75 } };
  const atmosphere = new THREE.Mesh(
    new THREE.SphereGeometry(1.022, 96, 64),
    new THREE.ShaderMaterial({
      uniforms: atmoUniforms,
      vertexShader: ATMO_VERT,
      fragmentShader: ATMO_FRAG,
      side: THREE.BackSide,
      transparent: true,
      blending: THREE.AdditiveBlending,
      depthWrite: false,
    }),
  );
  scene.add(atmosphere);

  // Stars: sparse and dim (no sci-fi field).
  {
    const n = 1800;
    const p = new Float32Array(n * 3);
    for (let i = 0; i < n; i++) {
      const v = new THREE.Vector3().randomDirection().multiplyScalar(40 + Math.random() * 20);
      p.set([v.x, v.y, v.z], i * 3);
    }
    const g = new THREE.BufferGeometry();
    g.setAttribute("position", new THREE.BufferAttribute(p, 3));
    scene.add(
      new THREE.Points(g, new THREE.PointsMaterial({ color: 0xdfe6ef, size: 1.1, sizeAttenuation: false, transparent: true, opacity: 0.55 })),
    );
  }

  // Morocco: country outline in gold (drawn progressively), administrative regions in ivory.
  const outline = boundaryLines(countryGeo, 1.0022, BRAND.gold, 0.95);
  outline.geometry.setDrawRange(0, 0);
  scene.add(outline);
  const regions = boundaryLines(regionsGeo, 1.0018, BRAND.ivory, 0);
  scene.add(regions);

  // 22 reference cities: dot + ring, warmer = more gold (measured trend, not a forecast).
  const cities = new THREE.Group();
  const maxSlope = Math.max(...trends.cities.map((c) => c.slope));
  for (const c of trends.cities) {
    const k = Math.max(0, c.slope) / maxSlope;
    const color = BRAND.ivory.clone().lerp(BRAND.gold, 0.35 + 0.65 * k);
    const pos = latLon(c.lat, c.lon, 1.003);
    const g = new THREE.Group();
    g.position.copy(pos);
    g.lookAt(pos.clone().multiplyScalar(2));
    const dot = new THREE.Mesh(
      new THREE.CircleGeometry(0.0017 + 0.0019 * k, 20),
      new THREE.MeshBasicMaterial({ color, transparent: true, opacity: 0, depthWrite: false }),
    );
    const ring = new THREE.Mesh(
      new THREE.RingGeometry(0.0042, 0.0049, 40),
      new THREE.MeshBasicMaterial({ color, transparent: true, opacity: 0, depthWrite: false, side: THREE.DoubleSide }),
    );
    g.add(dot, ring);
    g.userData = { k, dot, ring, phase: Math.random() * Math.PI * 2 };
    cities.add(g);
  }
  scene.add(cities);

  // A thin gold satellite orbit (sun-synchronous-like inclination), with one satellite.
  const orbit = new THREE.Group();
  {
    const curve = new THREE.EllipseCurve(0, 0, 1.42, 1.42, 0, Math.PI * 2);
    const pts = curve.getPoints(256).map((p) => new THREE.Vector3(p.x, 0, p.y));
    const line = new THREE.LineLoop(
      new THREE.BufferGeometry().setFromPoints(pts),
      new THREE.LineBasicMaterial({ color: BRAND.gold, transparent: true, opacity: 0.0, depthWrite: false }),
    );
    const sat = new THREE.Mesh(
      new THREE.SphereGeometry(0.008, 12, 12),
      new THREE.MeshBasicMaterial({ color: BRAND.gold, transparent: true, opacity: 0 }),
    );
    orbit.add(line, sat);
    orbit.rotation.set(98 * D2R, 0, 18 * D2R);
    orbit.userData = { line, sat };
  }
  scene.add(orbit);

  // ------------------------------------------------------------------ camera rig and scenes
  const rig = { lat: 15, lon: 40, dist: 5.2, tilt: 0, lookR: 0, shiftX: 0 };
  const layers = { outline: 0, regions: 0, cities: 0, orbit: 0, patch: 1 };
  let width = 1;
  let height = 1;

  function applyRig() {
    camera.position.copy(latLon(rig.lat - rig.tilt, rig.lon, rig.dist));
    camera.up.set(0, 1, 0);
    camera.lookAt(latLon(rig.lat, rig.lon, rig.lookR));
    camera.setViewOffset(width, height, -rig.shiftX * width, 0, width, height);
  }

  function applyLayers(time) {
    const count = outline.userData.count;
    outline.geometry.setDrawRange(0, Math.floor(count * Math.min(1, layers.outline)));
    outline.material.opacity = 0.95 * Math.min(1, layers.outline * 1.5);
    regions.material.opacity = 0.28 * layers.regions;
    patch.material.uniforms.opacity.value = layers.patch;
    for (const g of cities.children) {
      const { k, dot, ring, phase } = g.userData;
      dot.material.opacity = layers.cities;
      const pulse = reducedMotion ? 0.5 : (Math.sin(time * 0.0012 + phase) + 1) / 2;
      ring.scale.setScalar(1 + pulse * (0.8 + 1.2 * k));
      ring.material.opacity = layers.cities * (1 - pulse) * 0.7;
    }
    orbit.userData.line.material.opacity = 0.32 * layers.orbit;
    orbit.userData.sat.material.opacity = layers.orbit;
    if (!reducedMotion) orbit.userData.sat.position.copy(new THREE.Vector3(Math.cos(time * 0.00018) * 1.42, 0, Math.sin(time * 0.00018) * 1.42));
    else orbit.userData.sat.position.set(1.42, 0, 0);
  }

  // Tweens: each scene step animates rig/layers values; a new scene cancels the running one.
  let token = 0;
  function tween(target, to, ms) {
    const my = token;
    const from = Object.fromEntries(Object.keys(to).map((k) => [k, target[k]]));
    if (reducedMotion || ms <= 0) {
      Object.assign(target, to);
      return Promise.resolve();
    }
    const start = performance.now();
    return new Promise((resolve) => {
      const step = (now) => {
        if (my !== token) return resolve();
        const t = Math.min(1, (now - start) / ms);
        const e = ease(t);
        for (const k of Object.keys(to)) target[k] = lerp(from[k], to[k], e);
        if (t < 1) requestAnimationFrame(step);
        else resolve();
      };
      requestAnimationFrame(step);
    });
  }
  const wait = (ms) => new Promise((r) => setTimeout(r, reducedMotion ? 0 : ms));

  const SCENES = {
    /** 1 — From the whole planet to Morocco (≈ 11 s); the slide's text is timed in CSS. */
    async intro() {
      Object.assign(rig, { lat: 12, lon: 38, dist: 5.4, tilt: 0, lookR: 0, shiftX: 0 });
      Object.assign(layers, { outline: 0, regions: 0, cities: 0, orbit: 0, patch: 1 });
      const t0 = token;
      tween(layers, { orbit: 1 }, 2500);
      await tween(rig, { lat: 27, lon: -7, dist: 2.7 }, 6200);
      if (t0 !== token) return;
      tween(layers, { outline: 1 }, 2600);
      await tween(rig, { lat: 31.6, lon: -6.9, dist: 1.74, tilt: 7, lookR: 0.55, shiftX: 0.2 }, 4200);
      if (t0 !== token) return;
      tween(layers, { regions: 1, orbit: 0.35 }, 1400);
      await wait(300);
      await tween(layers, { cities: 1 }, 1200);
    },
    /** 2 — Low oblique view over Morocco with the measured warming of the 22 cities. */
    async problem() {
      tween(layers, { outline: 1, regions: 1, cities: 1, orbit: 0, patch: 1 }, 1200);
      await tween(rig, { lat: 31.2, lon: -7, dist: 1.56, tilt: 11, lookR: 0.72, shiftX: 0.25 }, 2600);
    },
    /** 8 — Back to the planet, then down to Morocco's farmland (≈ 9 s). */
    async closing() {
      Object.assign(rig, { lat: 8, lon: -42, dist: 5.6, tilt: 0, lookR: 0, shiftX: 0 });
      Object.assign(layers, { outline: 0, regions: 0, cities: 0, orbit: 0, patch: 1 });
      const t0 = token;
      tween(layers, { orbit: 1 }, 2000);
      await tween(rig, { lat: 29, lon: -8, dist: 2.3 }, 4200);
      if (t0 !== token) return;
      tween(layers, { outline: 1 }, 2400);
      await tween(rig, { lat: 32.4, lon: -6.4, dist: 1.6, tilt: 10, lookR: 0.68, shiftX: -0.24 }, 4200);
      if (t0 !== token) return;
      tween(layers, { regions: 0.7, cities: 1, orbit: 0.3 }, 1600);
    },
  };

  // ------------------------------------------------------------------ loop
  let running = false;
  function frame(time) {
    if (!running) return;
    applyRig();
    applyLayers(time);
    renderer.render(scene, camera);
    requestAnimationFrame(frame);
  }

  function resize() {
    const r = canvas.getBoundingClientRect();
    width = Math.max(1, Math.round(r.width));
    height = Math.max(1, Math.round(r.height));
    renderer.setSize(width, height, false);
    camera.aspect = width / height;
    camera.updateProjectionMatrix();
  }
  window.addEventListener("resize", resize);
  resize();

  return {
    play(name) {
      token++;
      if (!running) {
        running = true;
        requestAnimationFrame(frame);
      }
      return SCENES[name]?.();
    },
    stop() {
      token++;
      running = false;
    },
    ready: () =>
      new Promise((resolve) => {
        const imgs = [dayMap, nightMap, patchMap];
        const check = () => (imgs.every((t) => t.image && t.image.complete) ? resolve() : setTimeout(check, 50));
        check();
      }),
  };
}
