import { useEffect } from 'react';
import './ReceiptCard.css';

export default function ReceiptCard({
  asModal = false,
  open = true,
  onClose,
  status = 'success', // 'success' | 'warning' | 'error'
  eyebrow = 'SALO Official Receipt',
  title,
  subtitle,
  rows = [],
  children,
  note,
  actions,
  wide = false,
  ariaLabel,
}) {
  useEffect(() => {
    if (!asModal || !open || !onClose) return undefined;
    const onKeyDown = (e) => {
      if (e.key === 'Escape') onClose();
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [asModal, open, onClose]);

  if (asModal && !open) return null;

  const sealGlyph = status === 'error' ? '!' : status === 'warning' ? '…' : '✓';

  const card = (
    <article
      className={`salo-receipt-card${wide ? ' salo-receipt-card--wide' : ''}`}
      aria-label={ariaLabel || title || 'Receipt'}
      onClick={asModal ? (e) => e.stopPropagation() : undefined}
    >
      {asModal && onClose && (
        <button
          type="button"
          className="salo-receipt-card__close"
          onClick={onClose}
          aria-label="Close receipt"
        >
          ×
        </button>
      )}

      <header className="salo-receipt-card__header">
        <div className={`salo-receipt-card__seal salo-receipt-card__seal--${status}`} aria-hidden="true">
          <div className="salo-receipt-card__seal-inner">{sealGlyph}</div>
        </div>
        {eyebrow && <span className="salo-receipt-card__eyebrow">{eyebrow}</span>}
        {title && <h2 className="salo-receipt-card__title">{title}</h2>}
        {subtitle && <p className="salo-receipt-card__subtitle">{subtitle}</p>}
      </header>

      {rows.length > 0 && (
        <div className="salo-receipt-card__rows">
          {rows.map((row, idx) => (
            <div key={row.key || row.label || idx} className="salo-receipt-card__row">
              <span className="salo-receipt-card__row-label">{row.label}</span>
              <span className="salo-receipt-card__row-value">{row.value}</span>
            </div>
          ))}
        </div>
      )}

      {children}

      {note && <div className="salo-receipt-card__note">{note}</div>}

      {actions && (
        <div className="salo-receipt-card__actions salo-receipt-no-print">
          {actions}
        </div>
      )}
    </article>
  );

  if (asModal) {
    return (
      <div
        className="salo-receipt-backdrop"
        role="dialog"
        aria-modal="true"
        onClick={onClose}
      >
        {card}
      </div>
    );
  }

  return card;
}
