# Goalpilot — Stylesheet Plan
### Inspired by Atomberg UI Design Language

---

## 1. Design Philosophy

Atomberg's visual identity is **industrial-modern dark-tech**: jet black backgrounds, 
high-contrast amber-gold accents, bold geometric type, and wireframe/outline illustrations.
For Goalpilot, this translates to a goal-tracking app that feels **precise, purposeful, 
and energised** — like a cockpit dashboard for your ambitions.

**Aesthetic Direction**: Dark-first, high-contrast, data-forward minimalism.  
**Tone**: Confident, focused, performance-oriented.  
**Unforgettable Element**: The amber pulse — every active goal glows with Atomberg's 
signature yellow, making progress feel viscerally alive.

---

## 2. Color Palette

```css
:root {
  /* === CORE BRAND COLORS (from Atomberg UI) === */
  --color-void:        #080808;   /* App background — deeper than Atomberg's #0A0A0A */
  --color-surface:     #111111;   /* Card/panel background */
  --color-surface-2:   #1A1A1A;   /* Elevated surface (modals, dropdowns) */
  --color-surface-3:   #222222;   /* Hover states on cards */
  --color-border:      #2A2A2A;   /* Subtle dividers */
  --color-border-soft: #1E1E1E;   /* Very subtle separators */

  /* === ATOMBERG AMBER — Primary Accent === */
  --color-amber:       #F5A623;   /* Primary CTA, active states — exact Atomberg yellow */
  --color-amber-light: #FFB93E;   /* Hover on amber elements */
  --color-amber-dark:  #D4891A;   /* Pressed state */
  --color-amber-muted: rgba(245, 166, 35, 0.12); /* Amber tint for backgrounds */
  --color-amber-glow:  rgba(245, 166, 35, 0.25); /* Glow / shadow for active items */

  /* === TEXT HIERARCHY === */
  --color-text-primary:   #FFFFFF;         /* Headings, key labels */
  --color-text-secondary: rgba(255,255,255,0.65); /* Body, descriptions */
  --color-text-tertiary:  rgba(255,255,255,0.35); /* Placeholders, disabled */
  --color-text-inverse:   #080808;         /* Text on amber backgrounds */

  /* === SEMANTIC COLORS === */
  --color-success:     #4CAF79;   /* Completed goals */
  --color-success-bg:  rgba(76, 175, 121, 0.10);
  --color-warning:     #F5A623;   /* At-risk (reuse amber) */
  --color-danger:      #E05252;   /* Overdue / failed */
  --color-danger-bg:   rgba(224, 82, 82, 0.10);
  --color-info:        #5B9CF6;   /* Informational states */

  /* === OVERLAY & GLASS === */
  --color-overlay:     rgba(0, 0, 0, 0.70);
  --color-glass:       rgba(255, 255, 255, 0.04);
  --color-glass-border:rgba(255, 255, 255, 0.08);
}
```

---

## 3. Typography

Atomberg uses a **bold, geometric sans-serif** for display and a **clean, readable** 
font for body. Goalpilot will follow this with a premium-tech pairing.

```css
/* === FONT IMPORTS === */
@import url('https://fonts.googleapis.com/css2?family=DM+Sans:wght@300;400;500;600;700&family=Space+Mono:wght@400;700&display=swap');

/* Alternatively via <link>:
   Display/Headings: "DM Sans" (700) — matches Atomberg's bold geometric sans
   Body:             "DM Sans" (400, 500) — unified family, clean hierarchy
   Mono/Data:        "Space Mono" — for goal metrics, percentages, timers
*/

:root {
  /* === FONT FAMILIES === */
  --font-display: 'DM Sans', sans-serif;
  --font-body:    'DM Sans', sans-serif;
  --font-mono:    'Space Mono', monospace;

  /* === FONT SIZES (Fluid Scale) === */
  --text-xs:   0.75rem;    /* 12px — labels, badges */
  --text-sm:   0.875rem;   /* 14px — secondary text */
  --text-base: 1rem;       /* 16px — body */
  --text-md:   1.125rem;   /* 18px — card titles */
  --text-lg:   1.25rem;    /* 20px — section headers */
  --text-xl:   1.5rem;     /* 24px — page titles */
  --text-2xl:  2rem;       /* 32px — hero numbers */
  --text-3xl:  2.5rem;     /* 40px — dashboard metric */
  --text-4xl:  3.5rem;     /* 56px — landing hero */

  /* === FONT WEIGHTS === */
  --weight-light:   300;
  --weight-regular: 400;
  --weight-medium:  500;
  --weight-semibold:600;
  --weight-bold:    700;

  /* === LINE HEIGHTS === */
  --leading-tight:  1.1;
  --leading-snug:   1.3;
  --leading-normal: 1.5;
  --leading-relaxed:1.7;

  /* === LETTER SPACING === */
  --tracking-tight:  -0.03em;
  --tracking-normal:  0;
  --tracking-wide:    0.06em;
  --tracking-widest:  0.12em;  /* All-caps labels, like Atomberg's nav */
}

/* === TYPOGRAPHY UTILITY CLASSES === */

/* Hero / Page Title — like "Hi, Sarvesh" in Atomberg */
.text-hero {
  font-family: var(--font-display);
  font-size: var(--text-4xl);
  font-weight: var(--weight-bold);
  letter-spacing: var(--tracking-tight);
  line-height: var(--leading-tight);
  color: var(--color-text-primary);
}

/* Section Heading — like "Select and link device" */
.text-section {
  font-family: var(--font-display);
  font-size: var(--text-xl);
  font-weight: var(--weight-bold);
  letter-spacing: var(--tracking-tight);
  color: var(--color-text-primary);
}

/* Card Title */
.text-card-title {
  font-family: var(--font-display);
  font-size: var(--text-md);
  font-weight: var(--weight-semibold);
  color: var(--color-text-primary);
}

/* Label / Eyebrow — like Atomberg's amber pill labels */
.text-label {
  font-family: var(--font-display);
  font-size: var(--text-xs);
  font-weight: var(--weight-semibold);
  letter-spacing: var(--tracking-widest);
  text-transform: uppercase;
  color: var(--color-amber);
}

/* Metric / Number — for goal % and streaks */
.text-metric {
  font-family: var(--font-mono);
  font-size: var(--text-3xl);
  font-weight: var(--weight-bold);
  color: var(--color-amber);
  letter-spacing: var(--tracking-tight);
}

/* Body */
.text-body {
  font-family: var(--font-body);
  font-size: var(--text-base);
  font-weight: var(--weight-regular);
  line-height: var(--leading-normal);
  color: var(--color-text-secondary);
}
```

---

## 4. Spacing & Layout

```css
:root {
  /* === SPACING SCALE (8px base grid) === */
  --space-1:  0.25rem;   /* 4px */
  --space-2:  0.5rem;    /* 8px */
  --space-3:  0.75rem;   /* 12px */
  --space-4:  1rem;      /* 16px */
  --space-5:  1.25rem;   /* 20px */
  --space-6:  1.5rem;    /* 24px */
  --space-8:  2rem;      /* 32px */
  --space-10: 2.5rem;    /* 40px */
  --space-12: 3rem;      /* 48px */
  --space-16: 4rem;      /* 64px */
  --space-20: 5rem;      /* 80px */
  --space-24: 6rem;      /* 96px */

  /* === LAYOUT === */
  --container-max:   1280px;
  --container-pad:   var(--space-6);   /* 24px side padding */
  --sidebar-width:   260px;
  --topbar-height:   64px;

  /* === BORDER RADIUS === */
  --radius-sm:   6px;     /* Badges, chips */
  --radius-md:   12px;    /* Buttons, inputs */
  --radius-lg:   16px;    /* Cards — like Atomberg's rounded cards */
  --radius-xl:   24px;    /* Modals, panels */
  --radius-full: 9999px;  /* Pills, avatars — like Atomberg's "Connect" buttons */

  /* === GRID === */
  --grid-cols-mobile: 1;
  --grid-cols-tablet: 2;
  --grid-cols-desktop: 3;
  --grid-gap: var(--space-4);
}
```

---

## 5. Elevation & Shadows

Atomberg uses glowing amber shadows on active elements and subtle dark shadows on cards.

```css
:root {
  /* === SHADOW SYSTEM === */
  --shadow-xs:  0 1px 3px rgba(0,0,0,0.4);
  --shadow-sm:  0 2px 8px rgba(0,0,0,0.5);
  --shadow-md:  0 4px 16px rgba(0,0,0,0.6);
  --shadow-lg:  0 8px 32px rgba(0,0,0,0.7);
  --shadow-xl:  0 16px 48px rgba(0,0,0,0.8);

  /* === AMBER GLOW — Atomberg's signature accent shadows === */
  --glow-amber-sm:  0 0 12px rgba(245, 166, 35, 0.25);
  --glow-amber-md:  0 0 24px rgba(245, 166, 35, 0.35);
  --glow-amber-lg:  0 0 48px rgba(245, 166, 35, 0.20);

  /* === INSET SHADOWS (for pressed states) === */
  --shadow-inset: inset 0 1px 3px rgba(0,0,0,0.5);
}
```

---

## 6. Component Styles

### 6.1 Buttons

```css
/* Base button — matches Atomberg's rounded "Connect" CTAs */
.btn {
  display: inline-flex;
  align-items: center;
  gap: var(--space-2);
  padding: var(--space-3) var(--space-6);
  border-radius: var(--radius-full);
  font-family: var(--font-display);
  font-size: var(--text-sm);
  font-weight: var(--weight-semibold);
  letter-spacing: var(--tracking-wide);
  text-transform: uppercase;
  cursor: pointer;
  border: none;
  transition: all 0.2s ease;
}

/* Primary — amber fill (like Atomberg's "+" FAB button) */
.btn-primary {
  background: var(--color-amber);
  color: var(--color-text-inverse);
  box-shadow: var(--glow-amber-sm);
}
.btn-primary:hover {
  background: var(--color-amber-light);
  box-shadow: var(--glow-amber-md);
  transform: translateY(-1px);
}
.btn-primary:active {
  background: var(--color-amber-dark);
  transform: translateY(0);
  box-shadow: none;
}

/* Secondary — outlined (like Atomberg's "Connect" buttons in dark mode) */
.btn-secondary {
  background: transparent;
  color: var(--color-text-primary);
  border: 1.5px solid var(--color-border);
}
.btn-secondary:hover {
  border-color: var(--color-amber);
  color: var(--color-amber);
  box-shadow: var(--glow-amber-sm);
}

/* Ghost — text only */
.btn-ghost {
  background: transparent;
  color: var(--color-text-secondary);
}
.btn-ghost:hover {
  color: var(--color-amber);
  background: var(--color-amber-muted);
}

/* Icon FAB — like Atomberg's circular "+" button */
.btn-fab {
  width: 56px;
  height: 56px;
  border-radius: var(--radius-full);
  background: var(--color-amber);
  color: var(--color-text-inverse);
  display: flex;
  align-items: center;
  justify-content: center;
  box-shadow: var(--glow-amber-md), var(--shadow-lg);
}
```

### 6.2 Cards

```css
/* Base card — matches Atomberg's dark rounded cards */
.card {
  background: var(--color-surface);
  border: 1px solid var(--color-border);
  border-radius: var(--radius-lg);
  padding: var(--space-6);
  transition: all 0.2s ease;
}
.card:hover {
  background: var(--color-surface-3);
  border-color: rgba(245, 166, 35, 0.3);
  box-shadow: var(--glow-amber-sm), var(--shadow-md);
  transform: translateY(-2px);
}

/* Active / highlighted card */
.card-active {
  border-color: var(--color-amber);
  background: var(--color-amber-muted);
  box-shadow: var(--glow-amber-md);
}

/* Glass card — for overlay panels */
.card-glass {
  background: var(--color-glass);
  border: 1px solid var(--color-glass-border);
  backdrop-filter: blur(12px);
  -webkit-backdrop-filter: blur(12px);
  border-radius: var(--radius-xl);
}
```

### 6.3 Inputs & Forms

```css
.input {
  width: 100%;
  background: var(--color-surface);
  border: 1.5px solid var(--color-border);
  border-radius: var(--radius-md);
  padding: var(--space-3) var(--space-4);
  font-family: var(--font-body);
  font-size: var(--text-base);
  color: var(--color-text-primary);
  transition: border-color 0.15s, box-shadow 0.15s;
  outline: none;
}
.input::placeholder {
  color: var(--color-text-tertiary);
}
.input:focus {
  border-color: var(--color-amber);
  box-shadow: 0 0 0 3px var(--color-amber-muted);
}

/* Select */
.select {
  appearance: none;
  background-image: url("data:image/svg+xml,..."); /* amber chevron icon */
  background-repeat: no-repeat;
  background-position: right var(--space-4) center;
  padding-right: var(--space-10);
}
```

### 6.4 Progress / Goal Bars

```css
/* Progress bar — key Goalpilot component, styled in Atomberg amber */
.progress-track {
  width: 100%;
  height: 6px;
  background: var(--color-surface-3);
  border-radius: var(--radius-full);
  overflow: hidden;
}
.progress-fill {
  height: 100%;
  background: linear-gradient(90deg, var(--color-amber-dark), var(--color-amber-light));
  border-radius: var(--radius-full);
  box-shadow: var(--glow-amber-sm);
  transition: width 0.6s cubic-bezier(0.4, 0, 0.2, 1);
}

/* Circular progress — for goal completion rings */
.progress-ring {
  --ring-size: 80px;
  --ring-stroke: 6px;
  width: var(--ring-size);
  height: var(--ring-size);
  /* SVG stroke animation applied via JS */
  filter: drop-shadow(var(--glow-amber-sm));
}
```

### 6.5 Badges & Chips

```css
/* Badge — like Atomberg's amber pill labels */
.badge {
  display: inline-flex;
  align-items: center;
  gap: var(--space-1);
  padding: var(--space-1) var(--space-3);
  border-radius: var(--radius-full);
  font-size: var(--text-xs);
  font-weight: var(--weight-semibold);
  letter-spacing: var(--tracking-wide);
  text-transform: uppercase;
}
.badge-amber   { background: var(--color-amber-muted); color: var(--color-amber); }
.badge-success { background: var(--color-success-bg);  color: var(--color-success); }
.badge-danger  { background: var(--color-danger-bg);   color: var(--color-danger); }
```

### 6.6 Navigation / Sidebar

```css
/* Sidebar — adapts Atomberg's bottom nav pattern for desktop */
.sidebar {
  width: var(--sidebar-width);
  height: 100vh;
  background: var(--color-surface);
  border-right: 1px solid var(--color-border);
  display: flex;
  flex-direction: column;
  padding: var(--space-6) var(--space-4);
}
.nav-item {
  display: flex;
  align-items: center;
  gap: var(--space-3);
  padding: var(--space-3) var(--space-4);
  border-radius: var(--radius-md);
  color: var(--color-text-secondary);
  font-size: var(--text-sm);
  font-weight: var(--weight-medium);
  text-decoration: none;
  transition: all 0.15s ease;
}
.nav-item:hover {
  background: var(--color-amber-muted);
  color: var(--color-amber);
}
/* Active nav item — like Atomberg's highlighted bottom nav icon */
.nav-item.active {
  background: var(--color-amber-muted);
  color: var(--color-amber);
  font-weight: var(--weight-semibold);
}
.nav-item.active::before {
  content: '';
  position: absolute;
  left: 0;
  width: 3px;
  height: 100%;
  background: var(--color-amber);
  border-radius: 0 var(--radius-sm) var(--radius-sm) 0;
}
```

### 6.7 Avatar

```css
/* Avatar — inspired by Atomberg's circular profile avatar with amber ring */
.avatar {
  width: 48px;
  height: 48px;
  border-radius: var(--radius-full);
  background: var(--color-amber);
  border: 2.5px solid var(--color-amber);
  overflow: hidden;
  box-shadow: var(--glow-amber-sm);
}
.avatar-lg {
  width: 72px;
  height: 72px;
}
```

---

## 7. Motion & Animation

```css
:root {
  /* === TIMING === */
  --ease-out:     cubic-bezier(0.0, 0, 0.2, 1);
  --ease-in-out:  cubic-bezier(0.4, 0, 0.2, 1);
  --ease-spring:  cubic-bezier(0.34, 1.56, 0.64, 1);

  --duration-fast:   120ms;
  --duration-normal: 220ms;
  --duration-slow:   380ms;
}

/* Amber pulse — for active goals (Atomberg's glowing device dots) */
@keyframes amber-pulse {
  0%, 100% { box-shadow: 0 0 0 0 rgba(245, 166, 35, 0.5); }
  50%       { box-shadow: 0 0 0 8px rgba(245, 166, 35, 0); }
}
.pulse-amber {
  animation: amber-pulse 2s ease-in-out infinite;
}

/* Fade up — page entry transitions */
@keyframes fade-up {
  from { opacity: 0; transform: translateY(16px); }
  to   { opacity: 1; transform: translateY(0); }
}
.animate-fade-up {
  animation: fade-up var(--duration-slow) var(--ease-out) both;
}

/* Staggered children */
.stagger > *:nth-child(1) { animation-delay: 0ms; }
.stagger > *:nth-child(2) { animation-delay: 80ms; }
.stagger > *:nth-child(3) { animation-delay: 160ms; }
.stagger > *:nth-child(4) { animation-delay: 240ms; }

/* Progress fill animation */
@keyframes progress-grow {
  from { width: 0; }
}
.progress-fill { animation: progress-grow 0.8s var(--ease-out) both; }

/* Skeleton loading */
@keyframes shimmer {
  from { background-position: -200% 0; }
  to   { background-position: 200% 0; }
}
.skeleton {
  background: linear-gradient(90deg,
    var(--color-surface) 25%,
    var(--color-surface-3) 50%,
    var(--color-surface) 75%
  );
  background-size: 200% 100%;
  animation: shimmer 1.4s ease-in-out infinite;
  border-radius: var(--radius-sm);
}
```

---

## 8. Background & Texture Patterns

Atomberg uses dark backgrounds with subtle scene illustrations (wireframe style).

```css
/* App base background */
body {
  background-color: var(--color-void);
  background-image:
    radial-gradient(ellipse 60% 40% at 20% 10%, rgba(245,166,35,0.04) 0%, transparent 60%),
    radial-gradient(ellipse 40% 30% at 80% 90%, rgba(245,166,35,0.03) 0%, transparent 50%);
}

/* Dashboard hero banner — like Atomberg's room scene */
.hero-banner {
  background: linear-gradient(135deg, #0F0F0F 0%, #1A1400 100%);
  border-radius: var(--radius-xl);
  position: relative;
  overflow: hidden;
}
.hero-banner::after {
  content: '';
  position: absolute;
  inset: 0;
  background: radial-gradient(ellipse at 80% 50%, rgba(245,166,35,0.08) 0%, transparent 70%);
  pointer-events: none;
}

/* Atomberg-style wireframe/outline section backgrounds */
.section-outlined {
  border: 1px solid var(--color-border);
  background: var(--color-surface);
  border-radius: var(--radius-lg);
}
```

---

## 9. Utility Classes

```css
/* Visibility */
.sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0,0,0,0); }

/* Flexbox shortcuts */
.flex        { display: flex; }
.flex-center { display: flex; align-items: center; justify-content: center; }
.flex-between{ display: flex; align-items: center; justify-content: space-between; }
.flex-col    { flex-direction: column; }
.gap-2       { gap: var(--space-2); }
.gap-4       { gap: var(--space-4); }
.gap-6       { gap: var(--space-6); }

/* Grid */
.grid-cards {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
  gap: var(--grid-gap);
}

/* Truncation */
.truncate      { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.line-clamp-2  { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }

/* Divider */
.divider {
  height: 1px;
  background: var(--color-border);
  margin: var(--space-4) 0;
}
```

---

## 10. Responsive Breakpoints

```css
/* Atomberg is a mobile-first app; Goalpilot matches this priority */

/* Mobile (default)  — < 640px */
/* Tablet            — >= 640px */
@media (min-width: 640px)  { /* sm */ }
/* Desktop           — >= 1024px */
@media (min-width: 1024px) { /* lg */ }
/* Wide              — >= 1280px */
@media (min-width: 1280px) { /* xl */ }
```

---

## 11. Dark / Light Mode

Atomberg defaults to dark (the app has a dark-mode toggle). Goalpilot is dark-first.

```css
/* Goalpilot is dark by default. Light mode is an optional override. */
@media (prefers-color-scheme: light) {
  :root {
    --color-void:    #F5F5F5;
    --color-surface: #FFFFFF;
    --color-surface-2: #F0F0F0;
    --color-border:  #E0E0E0;
    --color-text-primary:   #0A0A0A;
    --color-text-secondary: rgba(10,10,10,0.65);
    --color-text-tertiary:  rgba(10,10,10,0.35);
    --color-text-inverse:   #FFFFFF;
    /* Amber stays the same — brand constant */
  }
}
/* Force dark (recommended default to match Atomberg's ethos) */
[data-theme="dark"] { /* apply dark vars */ }
[data-theme="light"] { /* apply light overrides */ }
```

---

## 12. File Structure Recommendation

```
src/
├── styles/
│   ├── tokens.css          ← All CSS variables (colors, spacing, typography)
│   ├── reset.css           ← Minimal modern CSS reset
│   ├── typography.css      ← Font imports + text utility classes
│   ├── components/
│   │   ├── buttons.css
│   │   ├── cards.css
│   │   ├── forms.css
│   │   ├── progress.css
│   │   ├── badges.css
│   │   ├── navigation.css
│   │   └── avatar.css
│   ├── layouts/
│   │   ├── sidebar.css
│   │   ├── topbar.css
│   │   └── grid.css
│   ├── animations.css      ← Keyframes + motion utilities
│   ├── utilities.css       ← Helper classes
│   └── main.css            ← Imports all of the above
```

---

## 13. Quick Reference: Atomberg → Goalpilot Mapping

| Atomberg UI Element         | Goalpilot Equivalent              |
|-----------------------------|-----------------------------------|
| Amber "Connect" button      | Primary CTA (Add Goal, Save)      |
| Dark card with amber border | Active goal card                  |
| Circular avatar with amber  | User profile widget               |
| "Hi, Sarvesh" hero section  | Dashboard welcome + today's focus |
| Wireframe device illustration| Onboarding / empty state art     |
| Bottom nav (active = amber) | Sidebar nav (active item)         |
| Amber FAB "+" button        | Add Goal floating button          |
| Device status dots (glowing)| Goal streak indicator (pulsing)   |
| Dark room scene background  | Dashboard hero banner gradient    |
| Product price / rating type | Goal metric / completion %        |

---

*This stylesheet plan should be implemented as CSS custom properties in `tokens.css` 
and consumed throughout the Goalpilot component library. All components inherit from 
the token layer, making future rebranding a single-file change.*
