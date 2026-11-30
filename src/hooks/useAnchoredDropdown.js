import { useLayoutEffect, useState } from 'react';

/**
 * Computes fixed viewport coordinates for a portaled suggestion dropdown
 * anchored to `anchorRef`, flipping above the input when space below is tight
 * (e.g. when a mobile keyboard is open or the input is near a modal footer).
 */
export function useAnchoredDropdown({ open, anchorRef, itemCount = 0 }) {
  const [style, setStyle] = useState(null);

  useLayoutEffect(() => {
    if (!open || typeof window === 'undefined') {
      return undefined;
    }

    const updatePosition = () => {
      const el = anchorRef.current;
      if (!el) return;

      const rect = el.getBoundingClientRect();
      const vv = window.visualViewport;
      const vpHeight = vv ? vv.height : window.innerHeight;
      const vpWidth = vv ? vv.width : window.innerWidth;
      const vpTop = vv ? vv.offsetTop : 0;
      const margin = 8;

      const spaceBelow = vpTop + vpHeight - rect.bottom - margin;
      const spaceAbove = rect.top - vpTop - margin;
      const maxCap = Math.min(240, Math.max(140, Math.round(vpHeight * 0.45)));
      const shouldFlipUp = spaceBelow < 160 && spaceAbove > spaceBelow;

      const maxHeight = Math.max(
        110,
        Math.min(maxCap, shouldFlipUp ? spaceAbove : spaceBelow)
      );

      const width = Math.min(rect.width, vpWidth - margin * 2);
      const left = Math.max(margin, Math.min(rect.left, vpWidth - width - margin));

      if (shouldFlipUp) {
        setStyle({
          position: 'fixed',
          left: `${left}px`,
          width: `${width}px`,
          bottom: `${window.innerHeight - rect.top + 4}px`,
          top: 'auto',
          maxHeight: `${maxHeight}px`,
          zIndex: 1200,
        });
      } else {
        setStyle({
          position: 'fixed',
          left: `${left}px`,
          width: `${width}px`,
          top: `${rect.bottom + 4}px`,
          bottom: 'auto',
          maxHeight: `${maxHeight}px`,
          zIndex: 1200,
        });
      }
    };

    updatePosition();
    const frame = window.requestAnimationFrame(updatePosition);
    window.addEventListener('scroll', updatePosition, true);
    window.addEventListener('resize', updatePosition);
    window.visualViewport?.addEventListener('resize', updatePosition);
    window.visualViewport?.addEventListener('scroll', updatePosition);

    return () => {
      window.cancelAnimationFrame(frame);
      window.removeEventListener('scroll', updatePosition, true);
      window.removeEventListener('resize', updatePosition);
      window.visualViewport?.removeEventListener('resize', updatePosition);
      window.visualViewport?.removeEventListener('scroll', updatePosition);
    };
  }, [open, anchorRef, itemCount]);

  return open ? style : null;
}

export function scrollFieldIntoView(target) {
  if (!target || typeof target.scrollIntoView !== 'function') return;
  window.setTimeout(() => {
    target.scrollIntoView({ block: 'center', behavior: 'smooth' });
  }, 120);
}
