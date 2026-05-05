document.addEventListener('DOMContentLoaded', function () {
  const settings = typeof sbhsSettings !== 'undefined' ? sbhsSettings : {
    headerOffset: 0,
    sectionHeight: 100,
    mobileBreakpoint: 768,
    mobileBehavior: 'horizontal',
    visualDebug: false
  };
  const visualDebugEnabled = !!settings.visualDebug;
  const debugEl = visualDebugEnabled ? document.getElementById('sbhs-debug') : null;
  const DEBUG_VERBOSE = visualDebugEnabled;

  const headerOffset = Number(settings.headerOffset) || 0;
  const mobileBreakpoint = Number(settings.mobileBreakpoint) || 768;
  const mobileBehavior = settings.mobileBehavior === 'stack' ? 'stack' : 'horizontal';
  const configuredReleaseThreshold = Number(settings.releaseThreshold);
  const verticalUnlockOffset = Number(settings.verticalUnlockOffset) || 0;
  const enableMobileHorizontal = mobileBehavior === 'horizontal';
  const sectionsData = [];
  const progressBySection = new WeakMap();
  const edgeReleaseBySection = new WeakMap();
  let activeLock = null;
  let lockScrollY = 0;
  let lockCooldownUntil = 0;
  let lastScrollY = window.pageYOffset || document.documentElement.scrollTop || 0;
  let touchLastY = null;
  const debugLines = [];

  const clamp = (value, min, max) => Math.min(Math.max(value, min), max);
  const getReleaseThreshold = () => (
    configuredReleaseThreshold > 0
      ? configuredReleaseThreshold
      : Math.max(window.innerHeight * 0.28, 120)
  );

  const log = (msg) => {
    if (!debugEl) return;
    debugLines.push(msg);
    if (debugLines.length > 12) debugLines.shift();
    debugEl.innerText = `DEBUG SBHS:\n${debugLines.join('\n')}`;
  };

  const logState = (label, extra = {}) => {
    if (!DEBUG_VERBOSE) return;
    const now = new Date();
    const t = `${String(now.getMinutes()).padStart(2, '0')}:${String(now.getSeconds()).padStart(2, '0')}.${String(now.getMilliseconds()).padStart(3, '0')}`;
    const y = Math.round(window.pageYOffset || document.documentElement.scrollTop || 0);
    const payload = {
      y,
      lockY: Math.round(lockScrollY),
      lock: !!activeLock,
      ...extra
    };
    const line = `${t} ${label} ${JSON.stringify(payload)}`;
    log(line);
    console.debug('SBHS', label, payload);
  };

  const hasTouch = () => ('ontouchstart' in window) || (navigator.maxTouchPoints || 0) > 0;
  const isDesktop = () => window.innerWidth >= mobileBreakpoint;
  const isHorizontalMode = () => isDesktop() || (enableMobileHorizontal && hasTouch());

  const resetSectionStyles = (section, track) => {
    section.style.setProperty('--sbhs-header-offset', '');
    track.style.transform = '';
  };

  const ensureSectionState = (section) => {
    if (typeof progressBySection.get(section) !== 'number') {
      progressBySection.set(section, 0);
    }
    if (!edgeReleaseBySection.get(section)) {
      edgeReleaseBySection.set(section, { direction: '', amount: 0 });
    }
  };

  const measure = () => {
    sectionsData.length = 0;

    const sections = document.querySelectorAll('.sbhs-scroll-section');
    sections.forEach((section) => {
      const track = section.querySelector('.sbhs-scroll-track');
      const panels = section.querySelectorAll('.sbhs-scroll-panel');
      if (!track || panels.length < 2) return;

      ensureSectionState(section);
      const previousProgress = progressBySection.get(section) || 0;
      resetSectionStyles(section, track);
      section.style.setProperty('--sbhs-header-offset', `${headerOffset}px`);

      const totalX = Math.max(0, track.scrollWidth - window.innerWidth);
      if (totalX <= 0) {
        progressBySection.set(section, 0);
        edgeReleaseBySection.set(section, { direction: '', amount: 0 });
        return;
      }

      const data = { section, track, totalX };
      const restoredProgress = clamp(previousProgress, 0, totalX);
      setProgress(data, restoredProgress);
      sectionsData.push(data);
    });
  };

  const setProgress = (data, value) => {
    const next = clamp(value, 0, data.totalX);
    progressBySection.set(data.section, next);
    data.track.style.transform = `translate3d(${-next}px,0,0)`;
    return next;
  };

  const resetEdgeRelease = (section) => {
    edgeReleaseBySection.set(section, { direction: '', amount: 0 });
  };

  const accumulateEdgeRelease = (section, direction, delta) => {
    const state = edgeReleaseBySection.get(section) || { direction: '', amount: 0 };
    const amount = state.direction === direction ? state.amount + Math.abs(delta) : Math.abs(delta);
    const next = { direction, amount };
    edgeReleaseBySection.set(section, next);
    return next.amount;
  };

  const getDocumentTop = (element) => {
    const y = window.pageYOffset || document.documentElement.scrollTop || 0;
    return element.getBoundingClientRect().top + y;
  };

  const lockSection = (data, direction = '') => {
    const currentProgress = progressBySection.get(data.section) || 0;

    // Evita lock inutili: se sei gia' all'inizio e stai andando su, o gia' alla fine e stai andando giu.
    if ((direction === 'up' && currentProgress <= 0) || (direction === 'down' && currentProgress >= data.totalX)) {
      logState('LOCK_SKIPPED', { dir: direction, progress: Math.round(currentProgress), totalX: Math.round(data.totalX) });
      return;
    }

    activeLock = data;
    lockScrollY = Math.max(0, getDocumentTop(data.section) - headerOffset);
    window.scrollTo(0, lockScrollY);
    document.body.classList.add('sbhs-vertical-locked');
    logState('LOCK', {
      dir: direction,
      totalX: Math.round(data.totalX),
      sectionTop: Math.round(getDocumentTop(data.section)),
      progress: Math.round(currentProgress)
    });
  };

  const unlockSection = (direction) => {
    if (!activeLock) return;

    const data = activeLock;
    resetEdgeRelease(data.section);
    activeLock = null;
    document.body.classList.remove('sbhs-vertical-locked');
    lockCooldownUntil = Date.now() + 250;
    const sectionTop = Math.round(getDocumentTop(data.section));
    const sectionHeight = Math.round(data.section.getBoundingClientRect().height);
    logState('UNLOCK_PRE', { dir: direction, sectionTop, sectionH: sectionHeight });

    if (direction === 'down') {
      window.scrollTo(0, Math.max(0, sectionTop + sectionHeight + verticalUnlockOffset));
    } else if (direction === 'up') {
      window.scrollTo(0, Math.max(0, sectionTop - headerOffset));
    }
    logState('UNLOCK_POST', { dir: direction });
  };

  const getSectionAtViewportTop = () => {
    const anchor = headerOffset + 2;
    for (const data of sectionsData) {
      const rect = data.section.getBoundingClientRect();
      if (rect.top <= anchor && rect.bottom > anchor) {
        return data;
      }
    }
    return null;
  };

  const getSectionCandidate = (direction) => {
    const anchor = headerOffset + 2;
    const viewportBottom = window.innerHeight || document.documentElement.clientHeight || 0;
    let visibleFallback = null;

    for (const data of sectionsData) {
      const rect = data.section.getBoundingClientRect();
      const currentProgress = progressBySection.get(data.section) || 0;
      const crossesAnchor = rect.top <= anchor && rect.bottom > anchor;

      if (crossesAnchor) {
        return data;
      }

      if (
        direction === 'up' &&
        currentProgress > 0 &&
        rect.top >= anchor &&
        rect.bottom <= viewportBottom
      ) {
        if (!visibleFallback || rect.top > visibleFallback.rect.top) {
          visibleFallback = { data, rect };
        }
      }
    }

    return visibleFallback ? visibleFallback.data : null;
  };

  const maybeAutoLock = (direction) => {
    if (!isHorizontalMode() || activeLock || Date.now() < lockCooldownUntil) return;
    if (!direction) return;

    const data = getSectionCandidate(direction);
    if (!data) return;

    const rect = data.section.getBoundingClientRect();
    const anchor = headerOffset + 2;
    const crossesAnchor = rect.top <= anchor && rect.bottom > anchor;
    const viewportBottom = window.innerHeight || document.documentElement.clientHeight || 0;
    const fullyVisible = rect.top >= anchor && rect.bottom <= viewportBottom;
    const currentProgress = progressBySection.get(data.section) || 0;
    const shouldLockDown = direction === 'down' && currentProgress < data.totalX;
    const shouldLockUp = direction === 'up' && currentProgress > 0 && fullyVisible;
    const shouldLock = shouldLockDown ? crossesAnchor : shouldLockUp;

    logState('AUTOLOCK_CHECK', {
      dir: direction,
      top: Math.round(rect.top),
      bottom: Math.round(rect.bottom),
      anchor,
      viewportBottom: Math.round(viewportBottom),
      crossesAnchor,
      fullyVisible,
      progress: Math.round(currentProgress),
      totalX: Math.round(data.totalX),
      shouldLock
    });

    if (shouldLock) {
      lockSection(data, direction);
    }
  };

  const handleLockedWheel = (deltaY) => {
    if (!activeLock) return;
    const current = progressBySection.get(activeLock.section) || 0;
    const next = setProgress(activeLock, current + deltaY);
    const releaseThreshold = getReleaseThreshold();
    logState('WHEEL_LOCKED', {
      deltaY: Math.round(deltaY),
      current: Math.round(current),
      next: Math.round(next),
      totalX: Math.round(activeLock.totalX),
      releaseThreshold: Math.round(releaseThreshold)
    });

    if (next >= activeLock.totalX && deltaY > 0) {
      setProgress(activeLock, activeLock.totalX);
      const releaseAmount = accumulateEdgeRelease(activeLock.section, 'down', deltaY);
      logState('EDGE_RELEASE_DOWN', {
        amount: Math.round(releaseAmount),
        threshold: Math.round(releaseThreshold)
      });
      if (releaseAmount >= releaseThreshold) {
        unlockSection('down');
      }
      return;
    }

    if (next <= 0 && deltaY < 0) {
      setProgress(activeLock, 0);
      resetEdgeRelease(activeLock.section);
      logState('EDGE_RELEASE_UP', {
        amount: 0,
        threshold: 0
      });
      unlockSection('up');
      return;
    }

    resetEdgeRelease(activeLock.section);

    if (debugEl) {
      const p = activeLock.totalX > 0 ? next / activeLock.totalX : 0;
      logState('PROGRESS', { p: Number(p.toFixed(3)), x: Math.round(next), max: Math.round(activeLock.totalX) });
    }
  };

  const refresh = () => {
    const sections = document.querySelectorAll('.sbhs-scroll-section');

    if (!isHorizontalMode()) {
      activeLock = null;
      document.body.classList.remove('sbhs-vertical-locked');
      document.body.classList.remove('sbhs-mobile-horizontal');
      sections.forEach((section) => {
        const track = section.querySelector('.sbhs-scroll-track');
        if (!track) return;
        resetSectionStyles(section, track);
        progressBySection.set(section, 0);
        edgeReleaseBySection.set(section, { direction: '', amount: 0 });
      });
      if (debugEl) {
        debugEl.innerText = 'DEBUG SBHS:\nmobile mode';
      }
      return;
    }

    if (!isDesktop()) {
      document.body.classList.add('sbhs-mobile-horizontal');
    } else {
      document.body.classList.remove('sbhs-mobile-horizontal');
    }

    measure();
    lastScrollY = window.pageYOffset || document.documentElement.scrollTop || 0;
    logState('REFRESH', { sections: sectionsData.length });
  };

  const onScroll = () => {
    if (!isHorizontalMode()) return;
    const currentY = window.pageYOffset || document.documentElement.scrollTop || 0;
    const direction = currentY > lastScrollY ? 'down' : currentY < lastScrollY ? 'up' : '';
    lastScrollY = currentY;

    if (activeLock) {
      const progress = progressBySection.get(activeLock.section) || 0;

      // Evita loop di rebound quando la sezione lockata parte da top:0:
      // in questo caso, se l'utente tira verso l'alto, sblocchiamo invece di forzare continuamente scrollTo(0).
      if (lockScrollY <= 2 && direction === 'up' && progress <= 0) {
        logState('UNLOCK_TOP_LOOP_GUARD', { currentY: Math.round(currentY), progress: Math.round(progress) });
        unlockSection('up');
        return;
      }

      if (Math.abs(currentY - lockScrollY) > 2) {
        logState('SCROLL_REBOUND', {
          currentY: Math.round(currentY),
          target: Math.round(lockScrollY),
          dir: direction,
          progress: Math.round(progress),
          totalX: Math.round(activeLock.totalX)
        });
        window.scrollTo(0, lockScrollY);
      }
      return;
    }
    maybeAutoLock(direction);
  };

  const onWheel = (event) => {
    if (!isDesktop()) return;

    if (!activeLock) {
      logState('WHEEL_FREE', { deltaY: Math.round(event.deltaY) });
      maybeAutoLock(event.deltaY > 0 ? 'down' : event.deltaY < 0 ? 'up' : '');
    }

    if (!activeLock) return;

    event.preventDefault();
    handleLockedWheel(event.deltaY);
  };

  const onKeyDown = (event) => {
    if (!isHorizontalMode() || !activeLock) return;

    let delta = 0;
    if (event.key === 'ArrowDown') delta = 60;
    if (event.key === 'ArrowUp') delta = -60;
    if (event.key === 'PageDown' || event.key === ' ') delta = window.innerHeight * 0.8;
    if (event.key === 'PageUp') delta = -window.innerHeight * 0.8;

    if (delta === 0) return;
    event.preventDefault();
    handleLockedWheel(delta);
  };

  const onTouchStart = (event) => {
    if (!isHorizontalMode()) return;
    if (!event.touches || !event.touches.length) return;
    touchLastY = event.touches[0].clientY;
  };

  const onTouchMove = (event) => {
    if (!isHorizontalMode()) return;
    if (!event.touches || !event.touches.length) return;

    const currentY = event.touches[0].clientY;
    if (touchLastY === null) {
      touchLastY = currentY;
      return;
    }

    const deltaY = touchLastY - currentY;
    touchLastY = currentY;

    if (!activeLock) {
      maybeAutoLock(deltaY > 0 ? 'down' : deltaY < 0 ? 'up' : '');
    }

    if (!activeLock) return;

    event.preventDefault();
    handleLockedWheel(deltaY);
  };

  const onTouchEnd = () => {
    touchLastY = null;
  };

  refresh();
  window.addEventListener('load', refresh);
  window.addEventListener('resize', refresh);
  window.addEventListener('scroll', onScroll, { passive: true });
  window.addEventListener('wheel', onWheel, { passive: false });
  window.addEventListener('keydown', onKeyDown, { passive: false });
  window.addEventListener('touchstart', onTouchStart, { passive: true });
  window.addEventListener('touchmove', onTouchMove, { passive: false });
  window.addEventListener('touchend', onTouchEnd, { passive: true });
  window.addEventListener('touchcancel', onTouchEnd, { passive: true });
});
