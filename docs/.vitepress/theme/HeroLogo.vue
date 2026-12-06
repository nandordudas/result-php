<!-- Animated, theme-aware copy of docs/public/logo.svg for the home hero. Inline (not <img>) so it can follow the `.dark` class; ids are prefixed because they live in the page document. -->
<template>
  <svg class="image-src hero-logo" viewBox="0 0 64 64" role="img" aria-label="result-php">
    <defs>
      <linearGradient id="hl-bg" x1="0" y1="0" x2="0" y2="1">
        <stop offset="0" style="stop-color: var(--hl-tile-top)" />
        <stop offset="1" style="stop-color: var(--hl-tile-bottom)" />
      </linearGradient>
      <linearGradient id="hl-rim" x1="0" y1="0" x2="0" y2="1">
        <stop offset="0" style="stop-color: var(--hl-rim-top)" />
        <stop offset="1" style="stop-color: var(--hl-rim-bottom)" />
      </linearGradient>
      <radialGradient id="hl-sheen" cx=".3" cy="0" r="1">
        <stop offset="0" stop-color="#fff" style="stop-opacity: var(--hl-sheen)" />
        <stop offset=".6" stop-color="#fff" stop-opacity="0" />
      </radialGradient>
      <linearGradient id="hl-flow" gradientUnits="userSpaceOnUse" x1="26" y1="0" x2="46" y2="0">
        <stop offset="0" style="stop-color: var(--hl-ok)" />
        <stop offset=".5" style="stop-color: var(--hl-mid)" />
        <stop offset="1" style="stop-color: var(--hl-err)" />
      </linearGradient>
      <linearGradient id="hl-shade" x1="0" y1="0" x2="0" y2="1">
        <stop offset="0" stop-color="#fff" stop-opacity=".28" />
        <stop offset=".45" stop-color="#fff" stop-opacity="0" />
        <stop offset="1" stop-color="#000" stop-opacity=".22" />
      </linearGradient>
      <filter id="hl-soft" filterUnits="userSpaceOnUse" x="0" y="0" width="64" height="64">
        <feGaussianBlur stdDeviation="2.2" />
      </filter>
      <path id="hl-arc" pathLength="1" d="M10.7 30.3l8.3 10C23 35 29 22.7 35.5 22.7c3 0 5.5 5 9.9 9.6l7.9 8" />
      <path id="hl-bar" pathLength="1" d="M53.3 23.9L37.7 40.3" />
    </defs>
    <rect
      x="2.3"
      y="2.3"
      width="59.4"
      height="59.4"
      rx="13"
      fill="url(#hl-bg)"
      stroke="url(#hl-rim)"
      stroke-width=".6"
    />
    <rect x="2.3" y="2.3" width="59.4" height="59.4" rx="13" fill="url(#hl-sheen)" />
    <g fill="none" stroke-linecap="round" stroke-linejoin="round">
      <g class="glow" filter="url(#hl-soft)" stroke-width="7">
        <use class="arc" href="#hl-arc" stroke="url(#hl-flow)" />
        <use class="bar" href="#hl-bar" style="stroke: var(--hl-err)" />
      </g>
      <g class="shadow" transform="translate(0 1.6)" filter="url(#hl-soft)" stroke-width="5.5">
        <use class="arc" href="#hl-arc" />
        <use class="bar" href="#hl-bar" />
      </g>
      <g class="mark" stroke-width="5.5">
        <use class="arc" href="#hl-arc" stroke="url(#hl-flow)" />
        <use class="bar" href="#hl-bar" style="stroke: var(--hl-err)" />
        <use class="arc" href="#hl-arc" stroke="url(#hl-shade)" />
        <use class="bar" href="#hl-bar" stroke="url(#hl-shade)" />
      </g>
    </g>
  </svg>
</template>

<style scoped>
.hero-logo {
  --hl-tile-top: #ffffff;
  --hl-tile-bottom: #e4e8f0;
  --hl-rim-top: #ffffff;
  --hl-rim-bottom: #b4bccb;
  --hl-sheen: 0.7;
  --hl-ok: #22a46b;
  --hl-mid: #b7875f;
  --hl-err: #e0505a;
  --hl-shadow: #334155;
  --hl-shadow-opacity: 0.35;
  --hl-glow: 0.3;
  filter: drop-shadow(0 24px 32px rgb(15 23 42 / 0.18));
}

.dark .hero-logo {
  --hl-tile-top: #3a4258;
  --hl-tile-bottom: #1f2435;
  --hl-rim-top: #6b7390;
  --hl-rim-bottom: #2c3244;
  --hl-sheen: 0.08;
  --hl-ok: #3dba7a;
  --hl-mid: #b98a6b;
  --hl-err: #e65c5c;
  --hl-shadow: #0b0e16;
  --hl-shadow-opacity: 0.7;
  --hl-glow: 0.45;
  filter: drop-shadow(0 24px 40px rgb(0 0 0 / 0.45));
}

.hero-logo rect,
.hero-logo stop {
  transition:
    fill 0.4s,
    stroke 0.4s,
    stop-color 0.4s;
}

.shadow {
  stroke: var(--hl-shadow);
  opacity: var(--hl-shadow-opacity);
}

.glow {
  opacity: var(--hl-glow);
}

/* Draw the check, let it flow into the cross, then keep the mark floating above its shadow. */
.arc,
.bar {
  stroke-dasharray: 1 2;
  animation: hl-draw 1.1s cubic-bezier(0.65, 0, 0.35, 1) both;
}

.bar {
  animation-duration: 0.35s;
  animation-delay: 0.95s;
}

.mark,
.glow {
  animation: hl-float 6s ease-in-out 1.4s infinite;
}

.glow {
  animation-name: hl-float, hl-breathe;
}

@keyframes hl-draw {
  from {
    stroke-dashoffset: 1.01;
  }
  to {
    stroke-dashoffset: 0;
  }
}

@keyframes hl-float {
  50% {
    transform: translateY(-1.2px);
  }
}

@keyframes hl-breathe {
  50% {
    opacity: calc(var(--hl-glow) * 1.6);
  }
}

@media (prefers-reduced-motion: reduce) {
  .arc,
  .bar,
  .mark,
  .glow {
    animation: none;
  }
}
</style>
