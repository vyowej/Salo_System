import { useEffect, useState } from 'react';
import Modal from '../common/Modal';
import Button from '../common/Button';
import Badge from '../common/Badge';

const CHANNEL_LABELS = {
  gcash: { name: 'GCash', accountLabel: 'GCash Mobile Number', placeholder: '09171234567' },
  maya: { name: 'Maya', accountLabel: 'Maya Mobile Number', placeholder: '09171234567' },
  card: { name: 'Credit / Debit Card', accountLabel: 'Card / Account Reference', placeholder: '4242 •••• •••• 4242' },
  bank_transfer: { name: 'Bank Transfer', accountLabel: 'Account Number', placeholder: '1234-5678-9012' },
};

export default function DemoPaymentModal({
  open,
  onClose,
  channel = 'gcash',
  onChannelChange = null,
  amount = 0,
  reference = '',
  defaultAccount = '',
  title = 'SALO Demo Online Payment',
  subtitle = 'Offline sandbox payment authorization — no real money is charged.',
  loading = false,
  error = '',
  onConfirm,
  onFail = null,
}) {
  const [accountValue, setAccountValue] = useState(defaultAccount || '');

  useEffect(() => {
    if (open) {
      setAccountValue(defaultAccount || '');
    }
  }, [open, defaultAccount]);

  const normalizedChannel = String(channel || 'gcash').toLowerCase();
  const meta = CHANNEL_LABELS[normalizedChannel] || CHANNEL_LABELS.gcash;
  const formattedAmount = Number(amount || 0).toLocaleString('en-PH', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  });

  return (
    <Modal
      open={open}
      onClose={() => !loading && onClose?.()}
      title={title}
      description={subtitle}
      size="sm"
      footer={(
        <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', width: '100%', gap: 8, flexWrap: 'wrap' }}>
          {typeof onFail === 'function' ? (
            <Button
              type="button"
              variant="ghost"
              size="sm"
              disabled={loading}
              onClick={() => onFail?.()}
              style={{ color: '#b91c1c' }}
            >
              Simulate Failed Payment
            </Button>
          ) : (
            <span />
          )}
          <div style={{ display: 'flex', gap: 8 }}>
            <Button type="button" variant="secondary" size="sm" onClick={onClose} disabled={loading}>
              Cancel
            </Button>
            <Button
              type="button"
              variant="primary"
              size="sm"
              loading={loading}
              onClick={() => onConfirm?.({ channel: normalizedChannel, account: accountValue.trim() })}
            >
              Confirm &amp; Pay ₱{formattedAmount}
            </Button>
          </div>
        </div>
      )}
    >
      <div style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
        <div
          style={{
            display: 'flex',
            justifyContent: 'space-between',
            alignItems: 'center',
            padding: '12px 14px',
            borderRadius: 10,
            background: 'var(--surface-secondary)',
            border: '1px solid var(--border-secondary)',
          }}
        >
          <div>
            <span style={{ fontSize: 11, color: 'var(--text-muted)', display: 'block' }}>Amount Due</span>
            <strong style={{ fontSize: 20, color: 'var(--accent)' }}>₱{formattedAmount}</strong>
          </div>
          <Badge variant="info" size="sm">{meta.name}</Badge>
        </div>

        {typeof onChannelChange === 'function' && (
          <div style={{ display: 'flex', flexDirection: 'column', gap: 6 }}>
            <label htmlFor="demo-payment-channel" style={{ fontSize: 12, fontWeight: 600, color: 'var(--text-secondary)' }}>
              Payment Channel
            </label>
            <select
              id="demo-payment-channel"
              value={normalizedChannel}
              disabled={loading}
              onChange={(e) => onChannelChange(e.target.value)}
              style={{
                padding: '9px 12px',
                borderRadius: 8,
                border: '1px solid var(--border-primary)',
                background: 'var(--surface-primary)',
                color: 'var(--text-primary)',
                fontSize: 13,
              }}
            >
              <option value="gcash">GCash</option>
              <option value="maya">Maya</option>
              <option value="bank_transfer">Bank Transfer</option>
            </select>
          </div>
        )}

        {reference && (
          <div style={{ fontSize: 12, color: 'var(--text-secondary)' }}>
            Transaction Reference: <strong style={{ color: 'var(--text-primary)' }}>{reference}</strong>
          </div>
        )}

        <div style={{ display: 'flex', flexDirection: 'column', gap: 6 }}>
          <label htmlFor="demo-payment-account" style={{ fontSize: 12, fontWeight: 600, color: 'var(--text-secondary)' }}>
            {meta.accountLabel}
          </label>
          <input
            id="demo-payment-account"
            type="text"
            value={accountValue}
            disabled={loading}
            onChange={(e) => setAccountValue(e.target.value)}
            placeholder={meta.placeholder}
            style={{
              padding: '9px 12px',
              borderRadius: 8,
              border: '1px solid var(--border-primary)',
              background: 'var(--surface-primary)',
              color: 'var(--text-primary)',
              fontSize: 13,
            }}
          />
        </div>

        {error && (
          <p role="alert" style={{ margin: 0, fontSize: 12, color: '#b91c1c', fontWeight: 600 }}>
            {error}
          </p>
        )}
      </div>
    </Modal>
  );
}
