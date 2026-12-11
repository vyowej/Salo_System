import { Link } from 'react-router-dom';
import Button from '../../../components/common/Button';
import ReceiptCard from '../../../components/common/ReceiptCard';
import { formatPesoAmount } from '../../customer/utils/paymentSummaryUtils';
import './OrderReceiptView.css';

function formatManilaReceiptTime(iso) {
  if (!iso) return '—';
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return '—';
  return new Intl.DateTimeFormat('en-PH', {
    timeZone: 'Asia/Manila',
    year: 'numeric',
    month: 'short',
    day: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
    hour12: true,
  }).format(date);
}

function formatPaymentMethodLabel(method) {
  switch (String(method || '').toLowerCase()) {
    case 'cod':
    case 'cash':
      return 'Cash on Delivery (COD)';
    case 'e_wallet':
      return 'E-Wallet';
    case 'online_banking':
      return 'Online Banking';
    case 'card':
      return 'Card';
    default:
      return method ? String(method).toUpperCase() : '—';
  }
}

export default function OrderReceiptView({
  receipt,
  backTo,
  backLabel = 'Back',
}) {
  if (!receipt) return null;

  const isDelivery = receipt.order_type === 'delivery';
  const isRider = receipt.role === 'rider';
  const isRestaurant = receipt.role === 'restaurant';
  const isCustomer = receipt.role === 'customer';
  const items = Array.isArray(receipt.items) ? receipt.items : [];
  const siblings = Array.isArray(receipt.sibling_orders) ? receipt.sibling_orders : [];

  const metaRows = [
    { label: 'Receipt Number', value: receipt.receipt_number || '—' },
    { label: 'Order Reference', value: receipt.order_reference || '—' },
    { label: 'Restaurant', value: receipt.restaurant_name || '—' },
    { label: 'Order Type', value: isDelivery ? 'Delivery' : receipt.order_type === 'dine_in' ? 'Dine-in' : 'Pickup' },
    { label: 'Placed (Manila)', value: formatManilaReceiptTime(receipt.placed_at) },
    { label: isDelivery ? 'Delivered (Manila)' : 'Completed (Manila)', value: formatManilaReceiptTime(receipt.finalized_at) },
  ];

  if (isCustomer && isDelivery && receipt.delivery_address_text) {
    metaRows.push({ label: 'Delivery Address', value: receipt.delivery_address_text });
  }
  if (isCustomer && isDelivery && receipt.rider_first_name) {
    metaRows.push({ label: 'Rider', value: receipt.rider_first_name });
  }
  if (isRestaurant && receipt.customer_name) {
    metaRows.push({ label: 'Customer', value: receipt.customer_name });
  }
  if (isRider) {
    if (receipt.pickup_address_text) metaRows.push({ label: 'Pickup Address', value: receipt.pickup_address_text });
    if (receipt.dropoff_address_text) metaRows.push({ label: 'Drop-off Address', value: receipt.dropoff_address_text });
  }

  return (
    <div className="salo-receipt-page">
      <ReceiptCard
        wide
        status="success"
        eyebrow="SALO Official Receipt"
        title={isRider ? 'Delivery Receipt' : isRestaurant ? 'Order Receipt' : 'Official Order Summary'}
        subtitle={`${receipt.restaurant_name || 'SALO'} · ${receipt.order_reference || ''}`}
        ariaLabel={`Receipt ${receipt.receipt_number}`}
        rows={metaRows}
        actions={
          <>
            {backTo && (
              <Link to={backTo} style={{ textDecoration: 'none', display: 'flex' }}>
                <Button type="button" variant="outline" fullWidth>
                  ← {backLabel}
                </Button>
              </Link>
            )}
            <Button type="button" variant="primary" fullWidth onClick={() => window.print()}>
              Print receipt
            </Button>
          </>
        }
      >
        {!isRider && items.length > 0 && (
          <>
            <div className="salo-receipt-card__divider" />
            <section className="salo-receipt-items-section" aria-label="Items" style={{ margin: 0 }}>
              <h2 style={{ margin: '0 0 8px', fontSize: 12, textTransform: 'uppercase', letterSpacing: '0.05em', color: 'var(--text-muted)' }}>
                Items Ordered
              </h2>
              <table className="salo-receipt-table">
                <thead>
                  <tr>
                    <th>Item</th>
                    <th className="is-right">Qty</th>
                    <th className="is-right">Amount</th>
                  </tr>
                </thead>
                <tbody>
                  {items.map((item) => (
                    <tr key={item.order_item_id}>
                      <td>
                        <div className="salo-receipt-item-name">{item.item_name}</div>
                        {Array.isArray(item.add_ons) && item.add_ons.length > 0 && (
                          <div className="salo-receipt-item-addons">
                            {item.add_ons.map((ao) => ao.option_name).filter(Boolean).join(', ')}
                          </div>
                        )}
                      </td>
                      <td className="is-right">{item.quantity}</td>
                      <td className="is-right">{formatPesoAmount(item.line_total)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </section>
          </>
        )}

        <div className="salo-receipt-card__divider" />

        <div className="salo-receipt-card__rows">
          {!isRider && (
            <div className="salo-receipt-card__row">
              <span className="salo-receipt-card__row-label">Food Subtotal</span>
              <span className="salo-receipt-card__row-value">{formatPesoAmount(receipt.subtotal_amount)}</span>
            </div>
          )}
          <div className="salo-receipt-card__row">
            <span className="salo-receipt-card__row-label">Delivery Fee</span>
            <span className="salo-receipt-card__row-value">
              {isDelivery ? formatPesoAmount(receipt.delivery_fee) : 'No delivery fee'}
            </span>
          </div>
          <div className="salo-receipt-card__row" style={{ fontSize: 15, paddingTop: 4 }}>
            <strong style={{ color: 'var(--text-heading)' }}>{isRider ? 'Order Total' : 'Grand Total'}</strong>
            <strong style={{ color: 'var(--salo-terracotta, #d65a2e)', fontSize: 16 }}>
              {formatPesoAmount(receipt.total_amount)}
            </strong>
          </div>
          <div className="salo-receipt-card__row" style={{ paddingTop: 6 }}>
            <span className="salo-receipt-card__row-label">Payment Method</span>
            <span className="salo-receipt-card__row-value">{formatPaymentMethodLabel(receipt.payment_method)}</span>
          </div>
          <div className="salo-receipt-card__row">
            <span className="salo-receipt-card__row-label">Payment Status</span>
            <span className="salo-receipt-card__row-value">{receipt.payment_status_label || receipt.payment_status}</span>
          </div>
          {isRider && receipt.payment_method === 'cod' && receipt.cod_amount_collected != null && (
            <div className="salo-receipt-card__row">
              <span className="salo-receipt-card__row-label">COD collected</span>
              <span className="salo-receipt-card__row-value">{formatPesoAmount(receipt.cod_amount_collected)}</span>
            </div>
          )}
          {(isRider || isRestaurant) && receipt.cod_remittance_status && (
            <div className="salo-receipt-card__row">
              <span className="salo-receipt-card__row-label">COD Remittance</span>
              <span className="salo-receipt-card__row-value">{receipt.cod_remittance_status}</span>
            </div>
          )}
        </div>

        {siblings.length > 0 && (
          <div className="salo-receipt-card__note">
            <strong>Part of Multi-Restaurant Checkout:</strong>{' '}
            {siblings.map((s) => `${s.restaurant_name} (${s.order_reference})`).join(', ')}
          </div>
        )}
      </ReceiptCard>
    </div>
  );
}
