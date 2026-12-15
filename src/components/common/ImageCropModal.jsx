import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import Modal from './Modal';
import Button from './Button';
import './ImageCropModal.css';

const DEFAULT_ADJUSTMENTS = {
  brightness: 100,
  contrast: 100,
  saturation: 100,
};

function resolveOutputMime(file, outputMime) {
  if (outputMime && outputMime !== 'auto') return outputMime;
  if (file?.type === 'image/png') return 'image/png';
  if (file?.type === 'image/webp') return 'image/webp';
  return 'image/jpeg';
}

function getViewportSize(aspectRatio) {
  const safeAspect = Number.isFinite(aspectRatio) && aspectRatio > 0 ? aspectRatio : 1;
  const maxWidth = typeof window !== 'undefined'
    ? Math.max(260, Math.min(420, window.innerWidth - 88))
    : 380;
  const maxHeight = 320;

  let width = maxWidth;
  let height = Math.round(width / safeAspect);

  if (height > maxHeight) {
    height = maxHeight;
    width = Math.round(height * safeAspect);
  }

  return { width: Math.max(180, width), height: Math.max(140, height) };
}

/**
 * Reusable HTML5-Canvas image crop, transform & color adjustment modal (zero external dependencies).
 * Supports Logo (1:1), Cover Photo (16:9 / 3:1), Menu Item photos (4:3), and custom aspect ratios.
 */
export default function ImageCropModal({
  open,
  file,
  imageSrc = '',
  title = 'Crop & adjust photo',
  aspectRatio = 1,
  aspectOptions = null,
  cropShape = 'rect',
  outputWidth = 800,
  outputMime = 'auto',
  confirmLabel = 'Apply & Save',
  skipLabel = '',
  onSkip,
  onCancel,
  onConfirm,
}) {
  const [imageUrl, setImageUrl] = useState('');
  const [naturalSize, setNaturalSize] = useState({ width: 0, height: 0 });
  const [activeAspect, setActiveAspect] = useState(aspectRatio);
  const [zoom, setZoom] = useState(1);
  const [offset, setOffset] = useState({ x: 0, y: 0 });
  const [quarterTurns, setQuarterTurns] = useState(0);
  const [straighten, setStraighten] = useState(0);
  const [flipX, setFlipX] = useState(false);
  const [flipY, setFlipY] = useState(false);
  const [adjustments, setAdjustments] = useState(DEFAULT_ADJUSTMENTS);
  const [activeTab, setActiveTab] = useState('crop');
  const [dragging, setDragging] = useState(false);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  const dragStartRef = useRef({ x: 0, y: 0, origX: 0, origY: 0 });
  const imgRef = useRef(null);

  const resetTransforms = useCallback(() => {
    setZoom(1);
    setOffset({ x: 0, y: 0 });
    setQuarterTurns(0);
    setStraighten(0);
    setFlipX(false);
    setFlipY(false);
    setAdjustments(DEFAULT_ADJUSTMENTS);
    setError('');
  }, []);

  useEffect(() => {
    if (!open || (!file && !imageSrc)) {
      setImageUrl('');
      setNaturalSize({ width: 0, height: 0 });
      resetTransforms();
      setActiveTab('crop');
      return undefined;
    }

    setActiveAspect(aspectRatio);
    resetTransforms();
    setActiveTab('crop');

    if (file) {
      const url = URL.createObjectURL(file);
      setImageUrl(url);
      return () => {
        URL.revokeObjectURL(url);
      };
    }

    setImageUrl(imageSrc);
    return undefined;
  }, [open, file, imageSrc, aspectRatio, resetTransforms]);

  const effectiveAspect = useMemo(() => {
    if (activeAspect === 'original' && naturalSize.width && naturalSize.height) {
      const rotated = Math.abs(quarterTurns) % 180 !== 0;
      return rotated
        ? naturalSize.height / naturalSize.width
        : naturalSize.width / naturalSize.height;
    }
    return Number(activeAspect) || aspectRatio || 1;
  }, [activeAspect, aspectRatio, naturalSize.height, naturalSize.width, quarterTurns]);

  const { width: frameWidth, height: frameHeight } = useMemo(
    () => getViewportSize(effectiveAspect),
    [effectiveAspect],
  );

  const isSideways = Math.abs(quarterTurns) % 180 !== 0;
  const effNaturalW = isSideways ? naturalSize.height : naturalSize.width;
  const effNaturalH = isSideways ? naturalSize.width : naturalSize.height;

  const baseScale = useMemo(() => {
    if (!effNaturalW || !effNaturalH) return 1;
    return Math.max(frameWidth / effNaturalW, frameHeight / effNaturalH);
  }, [effNaturalH, effNaturalW, frameHeight, frameWidth]);

  const clampOffset = useCallback((nextX, nextY, nextZoom, nextQuarterTurns = quarterTurns) => {
    if (!naturalSize.width || !naturalSize.height) return { x: 0, y: 0 };
    const rotated = Math.abs(nextQuarterTurns) % 180 !== 0;
    const effW = rotated ? naturalSize.height : naturalSize.width;
    const effH = rotated ? naturalSize.width : naturalSize.height;
    const scale = Math.max(frameWidth / effW, frameHeight / effH);
    const renderedEffW = effW * scale * nextZoom;
    const renderedEffH = effH * scale * nextZoom;
    const maxX = Math.max(0, (renderedEffW - frameWidth) / 2);
    const maxY = Math.max(0, (renderedEffH - frameHeight) / 2);
    return {
      x: Math.max(-maxX, Math.min(maxX, nextX)),
      y: Math.max(-maxY, Math.min(maxY, nextY)),
    };
  }, [frameHeight, frameWidth, naturalSize.height, naturalSize.width, quarterTurns]);

  useEffect(() => {
    setOffset((prev) => clampOffset(prev.x, prev.y, zoom, quarterTurns));
  }, [clampOffset, zoom, quarterTurns, frameWidth, frameHeight]);

  const handleImageLoad = (event) => {
    const img = event.currentTarget;
    setNaturalSize({
      width: img.naturalWidth || frameWidth,
      height: img.naturalHeight || frameHeight,
    });
  };

  const handlePointerDown = (event) => {
    event.preventDefault();
    setDragging(true);
    dragStartRef.current = {
      x: event.clientX,
      y: event.clientY,
      origX: offset.x,
      origY: offset.y,
    };
  };

  useEffect(() => {
    if (!dragging) return undefined;
    const onMove = (event) => {
      const dx = event.clientX - dragStartRef.current.x;
      const dy = event.clientY - dragStartRef.current.y;
      setOffset(clampOffset(dragStartRef.current.origX + dx, dragStartRef.current.origY + dy, zoom));
    };
    const onUp = () => setDragging(false);
    window.addEventListener('pointermove', onMove);
    window.addEventListener('pointerup', onUp);
    return () => {
      window.removeEventListener('pointermove', onMove);
      window.removeEventListener('pointerup', onUp);
    };
  }, [clampOffset, dragging, zoom]);

  const handleZoomChange = (nextZoom) => {
    const clamped = Math.max(1, Math.min(3, Number(nextZoom) || 1));
    setZoom(clamped);
    setOffset((prev) => clampOffset(prev.x, prev.y, clamped));
  };

  const handleWheel = (event) => {
    event.preventDefault();
    const delta = event.deltaY < 0 ? 0.1 : -0.1;
    handleZoomChange(Number((zoom + delta).toFixed(2)));
  };

  const handleRotateStep = (delta) => {
    const nextTurns = (quarterTurns + delta + 360) % 360;
    setQuarterTurns(nextTurns);
    setOffset((prev) => clampOffset(prev.x, prev.y, zoom, nextTurns));
  };

  const totalRotation = quarterTurns + straighten;
  const cssFilter = `brightness(${adjustments.brightness}%) contrast(${adjustments.contrast}%) saturate(${adjustments.saturation}%)`;
  const hasModifications = (
    zoom !== 1
    || offset.x !== 0
    || offset.y !== 0
    || quarterTurns !== 0
    || straighten !== 0
    || flipX
    || flipY
    || adjustments.brightness !== 100
    || adjustments.contrast !== 100
    || adjustments.saturation !== 100
  );

  const handleApply = async () => {
    if (!imgRef.current || !naturalSize.width || !naturalSize.height || saving) return;
    setSaving(true);
    setError('');

    try {
      let outW = Math.max(300, Math.round(outputWidth));
      let outH = Math.round(outW / effectiveAspect);
      if (outH < 300) {
        outH = 300;
        outW = Math.round(outH * effectiveAspect);
      }
      const canvas = document.createElement('canvas');
      canvas.width = outW;
      canvas.height = outH;
      const ctx = canvas.getContext('2d');
      if (!ctx) throw new Error('Unable to initialize image canvas.');

      const resolvedMime = resolveOutputMime(file, outputMime);
      if (resolvedMime === 'image/jpeg') {
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, outW, outH);
      }

      const ratioToOut = outW / frameWidth;
      const renderedW = naturalSize.width * baseScale * zoom;
      const renderedH = naturalSize.height * baseScale * zoom;
      const drawW = renderedW * ratioToOut;
      const drawH = renderedH * ratioToOut;

      ctx.save();
      ctx.imageSmoothingEnabled = true;
      ctx.imageSmoothingQuality = 'high';
      if ('filter' in ctx) {
        ctx.filter = cssFilter;
      }
      ctx.translate(outW / 2 + offset.x * ratioToOut, outH / 2 + offset.y * ratioToOut);
      ctx.rotate((totalRotation * Math.PI) / 180);
      ctx.scale(flipX ? -1 : 1, flipY ? -1 : 1);
      ctx.drawImage(imgRef.current, -drawW / 2, -drawH / 2, drawW, drawH);
      ctx.restore();

      const blob = await new Promise((resolve, reject) => {
        canvas.toBlob(
          (result) => (result ? resolve(result) : reject(new Error('Failed to export cropped image.'))),
          resolvedMime,
          0.92,
        );
      });

      const ext = resolvedMime === 'image/png' ? 'png' : resolvedMime === 'image/webp' ? 'webp' : 'jpg';
      const baseName = (file?.name || 'image').replace(/\.[^.]+$/, '');
      const croppedFile = new File([blob], `${baseName}-edited.${ext}`, { type: resolvedMime });
      await onConfirm(croppedFile);
    } catch (err) {
      setError(err?.message || 'Unable to process this image. If it is loaded from another domain, re-select the file from your device.');
    } finally {
      setSaving(false);
    }
  };

  const renderedW = naturalSize.width ? naturalSize.width * baseScale * zoom : frameWidth;
  const renderedH = naturalSize.height ? naturalSize.height * baseScale * zoom : frameHeight;

  return (
    <Modal
      open={open}
      onClose={saving ? undefined : onCancel}
      title={title}
      size="md"
      footer={(
        <div className="salo-crop-footer">
          <div className="salo-crop-footer-left">
            {hasModifications && (
              <Button type="button" variant="ghost" size="sm" onClick={resetTransforms} disabled={saving}>
                Reset
              </Button>
            )}
          </div>
          <div className="salo-crop-footer-right">
            {skipLabel && onSkip && (
              <Button type="button" variant="outline" size="sm" onClick={onSkip} disabled={saving}>
                {skipLabel}
              </Button>
            )}
            <Button type="button" variant="ghost" size="sm" onClick={onCancel} disabled={saving}>
              Cancel
            </Button>
            <Button type="button" variant="primary" size="sm" onClick={handleApply} loading={saving}>
              {confirmLabel}
            </Button>
          </div>
        </div>
      )}
    >
      <div className="salo-crop-body">
        <p className="salo-crop-hint">
          Drag to reposition, scroll or slide to zoom, and rotate or fine-tune before saving.
        </p>

        <div
          className={`salo-crop-viewport ${dragging ? 'is-dragging' : ''} ${cropShape === 'round' ? 'is-round-guide' : ''}`}
          style={{ width: `${frameWidth}px`, height: `${frameHeight}px` }}
          onPointerDown={handlePointerDown}
          onWheel={handleWheel}
        >
          {imageUrl && (
            <img
              ref={imgRef}
              src={imageUrl}
              alt="Crop preview"
              crossOrigin={file ? undefined : 'anonymous'}
              draggable={false}
              onLoad={handleImageLoad}
              style={{
                width: `${renderedW}px`,
                height: `${renderedH}px`,
                transform: `translate(${offset.x}px, ${offset.y}px) rotate(${totalRotation}deg) scaleX(${flipX ? -1 : 1}) scaleY(${flipY ? -1 : 1})`,
                filter: cssFilter,
              }}
            />
          )}
          <div className="salo-crop-grid" aria-hidden="true">
            <span className="salo-crop-grid-v1" />
            <span className="salo-crop-grid-v2" />
            <span className="salo-crop-grid-h1" />
            <span className="salo-crop-grid-h2" />
          </div>
          {cropShape === 'round' && <div className="salo-crop-round-ring" aria-hidden="true" />}
        </div>

        <div className="salo-crop-tabs" role="tablist" aria-label="Photo editor tools">
          <button
            type="button"
            role="tab"
            aria-selected={activeTab === 'crop'}
            className={`salo-crop-tab ${activeTab === 'crop' ? 'is-active' : ''}`}
            onClick={() => setActiveTab('crop')}
          >
            Crop &amp; Transform
          </button>
          <button
            type="button"
            role="tab"
            aria-selected={activeTab === 'adjust'}
            className={`salo-crop-tab ${activeTab === 'adjust' ? 'is-active' : ''}`}
            onClick={() => setActiveTab('adjust')}
          >
            Adjust Light &amp; Color
          </button>
        </div>

        {activeTab === 'crop' ? (
          <div className="salo-crop-controls">
            {Array.isArray(aspectOptions) && aspectOptions.length > 1 && (
              <div className="salo-crop-aspect-row" role="group" aria-label="Aspect ratio">
                {aspectOptions.map((option) => {
                  const selected = activeAspect === option.value;
                  return (
                    <button
                      key={option.label}
                      type="button"
                      className={`salo-crop-chip ${selected ? 'is-active' : ''}`}
                      onClick={() => setActiveAspect(option.value)}
                      disabled={saving}
                    >
                      {option.label}
                    </button>
                  );
                })}
              </div>
            )}

            <label className="salo-crop-slider-row">
              <span className="salo-crop-slider-header">
                <span>Zoom</span>
                <strong>{zoom.toFixed(2)}×</strong>
              </span>
              <div className="salo-crop-slider-input-wrap">
                <button
                  type="button"
                  className="salo-crop-step-btn"
                  onClick={() => handleZoomChange(Number((zoom - 0.15).toFixed(2)))}
                  disabled={saving || zoom <= 1}
                  aria-label="Zoom out"
                >
                  −
                </button>
                <input
                  type="range"
                  min="1"
                  max="3"
                  step="0.05"
                  value={zoom}
                  onChange={(e) => handleZoomChange(Number(e.target.value))}
                  disabled={saving}
                />
                <button
                  type="button"
                  className="salo-crop-step-btn"
                  onClick={() => handleZoomChange(Number((zoom + 0.15).toFixed(2)))}
                  disabled={saving || zoom >= 3}
                  aria-label="Zoom in"
                >
                  +
                </button>
              </div>
            </label>

            <label className="salo-crop-slider-row">
              <span className="salo-crop-slider-header">
                <span>Straighten</span>
                <strong>{straighten > 0 ? `+${straighten}°` : `${straighten}°`}</strong>
              </span>
              <input
                type="range"
                min="-45"
                max="45"
                step="1"
                value={straighten}
                onChange={(e) => setStraighten(Number(e.target.value))}
                disabled={saving}
              />
            </label>

            <div className="salo-crop-transform-actions" role="group" aria-label="Rotate and flip">
              <button
                type="button"
                className="salo-crop-action-btn"
                onClick={() => handleRotateStep(-90)}
                disabled={saving}
              >
                ↺ Rotate Left
              </button>
              <button
                type="button"
                className="salo-crop-action-btn"
                onClick={() => handleRotateStep(90)}
                disabled={saving}
              >
                ↻ Rotate Right
              </button>
              <button
                type="button"
                className={`salo-crop-action-btn ${flipX ? 'is-active' : ''}`}
                onClick={() => setFlipX((v) => !v)}
                disabled={saving}
              >
                ⇄ Flip H
              </button>
              <button
                type="button"
                className={`salo-crop-action-btn ${flipY ? 'is-active' : ''}`}
                onClick={() => setFlipY((v) => !v)}
                disabled={saving}
              >
                ⇅ Flip V
              </button>
            </div>
          </div>
        ) : (
          <div className="salo-crop-controls">
            <label className="salo-crop-slider-row">
              <span className="salo-crop-slider-header">
                <span>Brightness</span>
                <strong>{adjustments.brightness}%</strong>
              </span>
              <input
                type="range"
                min="50"
                max="150"
                step="1"
                value={adjustments.brightness}
                onChange={(e) => setAdjustments((prev) => ({ ...prev, brightness: Number(e.target.value) }))}
                disabled={saving}
              />
            </label>

            <label className="salo-crop-slider-row">
              <span className="salo-crop-slider-header">
                <span>Contrast</span>
                <strong>{adjustments.contrast}%</strong>
              </span>
              <input
                type="range"
                min="50"
                max="150"
                step="1"
                value={adjustments.contrast}
                onChange={(e) => setAdjustments((prev) => ({ ...prev, contrast: Number(e.target.value) }))}
                disabled={saving}
              />
            </label>

            <label className="salo-crop-slider-row">
              <span className="salo-crop-slider-header">
                <span>Saturation</span>
                <strong>{adjustments.saturation}%</strong>
              </span>
              <input
                type="range"
                min="0"
                max="200"
                step="1"
                value={adjustments.saturation}
                onChange={(e) => setAdjustments((prev) => ({ ...prev, saturation: Number(e.target.value) }))}
                disabled={saving}
              />
            </label>
          </div>
        )}

        {error && <p className="salo-crop-error" role="alert">{error}</p>}
      </div>
    </Modal>
  );
}
