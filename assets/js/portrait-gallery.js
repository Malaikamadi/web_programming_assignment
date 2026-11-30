/**
 * Django Girls Sierra Leone: "The Future of Tech Includes Her" portrait panorama.
 *
 * Progressive enhancement over the CSS-only curve in portrait-gallery.css (.portrait-card).
 * The same curve formulas run here on every animation frame so the ring can drift,
 * follow the cursor with depth parallax, be dragged on touch screens and be stepped
 * with the keyboard. Only transform, opacity and perspective-origin change per frame.
 *
 * Tune it from the markup, with no JS edits needed ([data-portrait-gallery] attributes):
 *   data-loop-seconds  seconds for every portrait to pass once (default 90, larger = slower)
 *   data-hover-factor  speed multiplier while hovered or focused (default 0.2, 0 = full stop)
 *   data-direction     "left" (default) or "right"
 * Curve shape and card size are CSS custom properties on .portrait-showcase.
 */
(() => {
  'use strict';

  const stage = document.querySelector('[data-portrait-gallery]');
  if (!stage) return;

  const section = stage.closest('.portrait-showcase') || stage.parentElement;
  const track = stage.querySelector('.portrait-track');
  const cards = Array.from(stage.querySelectorAll('.portrait-card'));
  const count = cards.length;
  if (!track || count < 2) return;

  const toggleBtn = section.querySelector('[data-gallery-toggle]');
  const prevBtn = section.querySelector('[data-gallery-prev]');
  const nextBtn = section.querySelector('[data-gallery-next]');
  const toggleText = toggleBtn ? toggleBtn.querySelector('[data-gallery-toggle-text]') : null;

  const toNumber = (value, fallback) => {
    const n = parseFloat(value);
    return Number.isFinite(n) ? n : fallback;
  };
  const clamp = (v, min, max) => Math.min(max, Math.max(min, v));
  const wrap = v => ((v % 1) + 1) % 1;
  const easeOutCubic = t => 1 - Math.pow(1 - t, 3);
  const easeInOutCubic = t => (t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2);

  const config = {
    loopSeconds: Math.max(10, toNumber(stage.dataset.loopSeconds, 90)),
    hoverFactor: clamp(toNumber(stage.dataset.hoverFactor, 0.2), 0, 1),
    direction: stage.dataset.direction === 'right' ? 1 : -1,
  };

  const reducedMotionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
  const finePointerQuery = window.matchMedia('(hover: hover) and (pointer: fine)');
  let reduce = reducedMotionQuery.matches;

  /* Geometry is read from CSS custom properties so CSS and JS share one source of truth. */
  const geo = { half: 0, step: 0.3, curve: 0.85, minScale: 0.5, maxRotate: 38 };
  function readGeometry() {
    const styles = getComputedStyle(stage);
    geo.half = stage.clientWidth / 2;
    geo.step = toNumber(styles.getPropertyValue('--step'), 0.3);
    geo.curve = toNumber(styles.getPropertyValue('--curve'), 0.85);
    geo.minScale = toNumber(styles.getPropertyValue('--min-scale'), 0.5);
    geo.maxRotate = toNumber(styles.getPropertyValue('--max-rotate'), 38);
  }

  /* State */
  let phase = 0.5 / count;          // identical to the static CSS arrangement
  let playing = !reduce;
  let userPaused = false;
  let speed = 0;                    // eased auto-play multiplier
  let hovering = false;
  let focused = false;
  let inView = !('IntersectionObserver' in window);
  let dragging = false;
  let dragPointerId = null;
  let lastPointerX = 0;
  let lastPointerTime = 0;
  let velocity = 0;                 // ring turns per second, from drag release
  let tween = null;                 // keyboard / button step animation
  let intro = null;                 // entrance animation timing
  let pendingIntro = false;
  let scrollShift = 0;
  const pointer = { x: 0, y: 0, tx: 0, ty: 0 };
  const zIndexCache = new Array(count).fill(-1);
  let rafId = 0;
  let lastTime = 0;

  function cardOffset(i) {
    return (wrap(i / count + phase) - 0.5) * count * geo.step;
  }

  function layout(now) {
    const { half, curve, minScale, maxRotate } = geo;

    for (let i = 0; i < count; i++) {
      const u = cardOffset(i);
      const uu = u * u;
      const side = u < 0 ? -1 : 1;

      let scale = minScale + (1 - minScale) * Math.min(uu, 1.3);
      let rotate = -clamp(u, -1.3, 1.3) * maxRotate;
      let x = u * (curve + (1 - curve) * uu) * half;
      // Depth parallax: nearer (larger) portraits follow the cursor further than distant ones.
      x += pointer.x * 18 * scale;
      let y = pointer.y * 10 * scale;
      let opacity = 1;

      if (intro) {
        const t = clamp((now - intro.start - intro.delays[i]) / intro.duration, 0, 1);
        const e = easeOutCubic(t);
        opacity = e;
        x += (1 - e) * side * half * 0.16;
        y += (1 - e) * 34;
        rotate += (1 - e) * -side * 12;
        scale *= 0.94 + 0.06 * e;
      }

      const card = cards[i];
      card.style.transform =
        `translate(-50%, -50%) translate3d(${x.toFixed(2)}px, ${y.toFixed(2)}px, 0) ` +
        `rotateY(${rotate.toFixed(3)}deg) scale(${scale.toFixed(4)})`;
      card.style.opacity = opacity >= 1 ? '' : opacity.toFixed(3);

      const z = Math.round(Math.abs(u) * 10);
      if (zIndexCache[i] !== z) {
        card.style.zIndex = String(z);
        zIndexCache[i] = z;
      }
    }

    track.style.perspectiveOrigin = `${(50 + pointer.x * 6).toFixed(2)}% ${(50 + pointer.y * 8).toFixed(2)}%`;
    track.style.transform = scrollShift ? `translate3d(0, ${scrollShift.toFixed(2)}px, 0)` : '';
  }

  function frame(now) {
    rafId = 0;
    const dt = lastTime ? Math.min((now - lastTime) / 1000, 0.064) : 0;
    lastTime = now;

    const targetSpeed = playing ? (hovering || focused ? config.hoverFactor : 1) : 0;
    const rate = playing ? 3.2 : 8.5;
    speed += (targetSpeed - speed) * (1 - Math.exp(-dt * rate));
    if (Math.abs(targetSpeed - speed) < 0.002) speed = targetSpeed;

    if (!dragging) {
      phase += (config.direction * speed * dt) / config.loopSeconds;
      if (velocity !== 0) {
        phase += velocity * dt;
        velocity *= Math.exp(-dt * 3.2);
        if (Math.abs(velocity) < 0.0005) velocity = 0;
      }
    }

    if (tween) {
      const t = clamp((now - tween.start) / tween.duration, 0, 1);
      const value = tween.distance * easeInOutCubic(t);
      phase += value - tween.applied;
      tween.applied = value;
      if (t >= 1) tween = null;
    }
    phase = wrap(phase);

    const follow = 1 - Math.exp(-dt * 4);
    pointer.x += (pointer.tx - pointer.x) * follow;
    pointer.y += (pointer.ty - pointer.y) * follow;
    const settling = Math.abs(pointer.tx - pointer.x) > 0.001 || Math.abs(pointer.ty - pointer.y) > 0.001;

    if (!reduce) {
      // Read before any style writes in this frame to avoid layout thrashing.
      const rect = section.getBoundingClientRect();
      const vh = window.innerHeight || 1;
      scrollShift = clamp((rect.top + rect.height / 2 - vh / 2) / vh, -1, 1) * 24;
    } else {
      scrollShift = 0;
    }

    if (intro && now - intro.start > intro.total) intro = null;

    layout(now);

    const moving = speed !== 0 || velocity !== 0 || tween || dragging || intro || settling;
    if (moving && inView && !document.hidden) {
      rafId = requestAnimationFrame(frame);
    } else {
      lastTime = 0;
    }
  }

  function wake() {
    if (!rafId && inView && !document.hidden) {
      rafId = requestAnimationFrame(frame);
    }
  }

  function startIntro() {
    pendingIntro = false;
    const order = cards
      .map((_, i) => ({ i, d: Math.abs(cardOffset(i)) }))
      .sort((a, b) => a.d - b.d);
    const delays = new Array(count).fill(0);
    order.forEach((entry, rank) => { delays[entry.i] = 60 + rank * 55; });
    intro = { start: performance.now(), delays, duration: 950, total: 60 + count * 55 + 950 };
  }

  function setPlaying(next) {
    playing = next;
    section.classList.toggle('is-paused', !playing);
    if (toggleBtn) {
      toggleBtn.setAttribute('aria-label', playing ? 'Pause portrait animation' : 'Play portrait animation');
      if (toggleText) toggleText.textContent = playing ? 'Pause' : 'Play';
    }
    wake();
  }

  /** +1 brings the next portrait in from the right; -1 goes back. */
  function stepBy(direction) {
    const distance = -direction / count;
    if (reduce) {
      tween = null;
      phase = wrap(phase + distance);
      layout(performance.now());
      return;
    }
    const remaining = tween ? tween.distance - tween.applied : 0;
    tween = { distance: distance + remaining, applied: 0, start: performance.now(), duration: 760 };
    velocity = 0;
    wake();
  }

  /* Controls */
  if (toggleBtn) {
    toggleBtn.addEventListener('click', () => {
      userPaused = playing;
      setPlaying(!playing);
    });
  }
  if (prevBtn) prevBtn.addEventListener('click', () => stepBy(-1));
  if (nextBtn) nextBtn.addEventListener('click', () => stepBy(1));

  stage.addEventListener('keydown', e => {
    if (e.key === 'ArrowRight') { e.preventDefault(); stepBy(1); }
    else if (e.key === 'ArrowLeft') { e.preventDefault(); stepBy(-1); }
  });
  stage.addEventListener('focus', () => { focused = true; wake(); });
  stage.addEventListener('blur', () => { focused = false; wake(); });

  /* Desktop: hover slows the ring, the cursor tilts the panorama */
  stage.addEventListener('pointerenter', e => {
    if (e.pointerType === 'mouse') { hovering = true; wake(); }
  });
  stage.addEventListener('pointerleave', e => {
    if (e.pointerType === 'mouse') { hovering = false; wake(); }
  });
  section.addEventListener('pointermove', e => {
    if (e.pointerType !== 'mouse' || reduce || !finePointerQuery.matches) return;
    const rect = section.getBoundingClientRect();
    pointer.tx = clamp(((e.clientX - rect.left) / rect.width - 0.5) * 2, -1, 1);
    pointer.ty = clamp(((e.clientY - rect.top) / rect.height - 0.5) * 2, -1, 1);
    wake();
  });
  section.addEventListener('pointerleave', () => {
    pointer.tx = 0;
    pointer.ty = 0;
    wake();
  });

  /* Touch and mouse drag (vertical swipes still scroll the page: touch-action: pan-y) */
  const turnsPerPixel = () => 1 / Math.max(1, geo.curve * geo.half) / (count * geo.step);

  stage.addEventListener('pointerdown', e => {
    if (dragging || (e.pointerType === 'mouse' && e.button !== 0)) return;
    dragging = true;
    dragPointerId = e.pointerId;
    lastPointerX = e.clientX;
    lastPointerTime = e.timeStamp;
    velocity = 0;
    tween = null;
    if (stage.setPointerCapture) stage.setPointerCapture(e.pointerId);
    stage.classList.add('is-dragging');
    wake();
  });

  stage.addEventListener('pointermove', e => {
    if (!dragging || e.pointerId !== dragPointerId) return;
    const dx = e.clientX - lastPointerX;
    const elapsed = Math.max(1, e.timeStamp - lastPointerTime) / 1000;
    const delta = dx * turnsPerPixel();
    phase = wrap(phase + delta);
    velocity = velocity * 0.6 + (delta / elapsed) * 0.4;
    lastPointerX = e.clientX;
    lastPointerTime = e.timeStamp;
    layout(performance.now());
  });

  const endDrag = e => {
    if (!dragging || e.pointerId !== dragPointerId) return;
    dragging = false;
    dragPointerId = null;
    if (e.timeStamp - lastPointerTime > 120 || reduce) velocity = 0;
    velocity = clamp(velocity, -0.25, 0.25);
    stage.classList.remove('is-dragging');
    wake();
  };
  stage.addEventListener('pointerup', endDrag);
  stage.addEventListener('pointercancel', endDrag);
  stage.addEventListener('lostpointercapture', endDrag);
  stage.addEventListener('dragstart', e => e.preventDefault());

  /* Visibility, scroll, resize and motion preferences */
  if ('IntersectionObserver' in window) {
    const observer = new IntersectionObserver(entries => {
      entries.forEach(entry => {
        inView = entry.isIntersecting;
        if (inView) {
          section.classList.add('is-visible');
          if (pendingIntro) startIntro();
          wake();
        }
      });
    }, { threshold: 0.12 });
    observer.observe(section);
  }

  document.addEventListener('visibilitychange', () => {
    if (document.hidden && rafId) {
      cancelAnimationFrame(rafId);
      rafId = 0;
      lastTime = 0;
    } else {
      wake();
    }
  });

  window.addEventListener('scroll', () => { if (!reduce) wake(); }, { passive: true });

  const onResize = () => {
    readGeometry();
    layout(performance.now());
  };
  if ('ResizeObserver' in window) {
    new ResizeObserver(onResize).observe(stage);
  } else {
    window.addEventListener('resize', onResize);
  }

  const onMotionPreference = e => {
    reduce = e.matches;
    if (reduce) {
      intro = null;
      velocity = 0;
      pointer.tx = pointer.ty = pointer.x = pointer.y = 0;
      setPlaying(false);
    } else if (!userPaused) {
      setPlaying(true);
    }
    layout(performance.now());
  };
  if (reducedMotionQuery.addEventListener) {
    reducedMotionQuery.addEventListener('change', onMotionPreference);
  } else if (reducedMotionQuery.addListener) {
    reducedMotionQuery.addListener(onMotionPreference);
  }

  /* Init */
  readGeometry();
  section.classList.add('is-enhanced');
  const startsBelowFold = section.getBoundingClientRect().top > window.innerHeight * 0.9;
  if (!reduce) {
    if (startsBelowFold && 'IntersectionObserver' in window) {
      pendingIntro = true;
      section.classList.add('has-entrance');
    } else {
      // Hero starts above the fold: reveal smoothly without hiding LCP text
      section.classList.add('is-visible');
      startIntro();
    }
  } else {
    section.classList.add('is-visible');
  }
  setPlaying(playing);
  layout(performance.now());
  wake();
})();
