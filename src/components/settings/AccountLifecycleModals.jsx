import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import Modal from '../common/Modal';
import Button from '../common/Button';
import Badge from '../common/Badge';
import { useAuth } from '../../hooks/useAuth';
import accountService from '../../services/accountService';

const INPUT_STYLE = {
  width: '100%',
  boxSizing: 'border-box',
  padding: '8px 10px',
  borderRadius: 'var(--radius-md)',
  border: '1px solid var(--border-primary)',
  background: 'var(--input-bg, var(--surface-primary))',
  color: 'var(--text-primary)',
  font: 'inherit',
};

export function AccountLifecycleCard({
  onOpenDeactivate,
  onOpenDelete,
  refreshKey = 0,
}) {
  const { user } = useAuth();
  const [pendingDeletion, setPendingDeletion] = useState(null);

  useEffect(() => {
    let active = true;
    if (!user || user.role === 'admin') return undefined;

    accountService.getLifecycleRequests()
      .then((requests) => {
        if (!active) return;
        const pending = (requests || []).find(
          (req) => req.request_type === 'deletion' && req.status === 'pending',
        );
        setPendingDeletion(pending || null);
      })
      .catch(() => {
        // Non-blocking
      });

    return () => {
      active = false;
    };
  }, [user, refreshKey]);

  if (user?.role === 'admin') {
    return (
      <section className="salo-settings-card">
        <div className="salo-settings-card-header">
          <div>
            <h3>Account lifecycle</h3>
            <p>Administrator accounts cannot be self-deactivated or self-deleted for platform security.</p>
          </div>
        </div>
      </section>
    );
  }

  return (
    <section
      className="salo-settings-danger-card"
      style={{ flexDirection: 'column', alignItems: 'stretch', gap: '16px' }}
      aria-label="Account deactivation and deletion"
    >
      <div>
        <p className="salo-settings-danger-eyebrow">Personal account</p>
        <h3 className="salo-settings-danger-title">Account deactivation &amp; deletion</h3>
        <p className="salo-settings-danger-desc">
          Temporarily disable your personal SALO login or request permanent account deletion.
          Your personal account covers all workspaces linked to your email.
        </p>
      </div>

      <div style={{ display: 'flex', flexDirection: 'column', gap: '14px' }}>
        <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: '12px', flexWrap: 'wrap' }}>
          <div style={{ flex: '1 1 240px' }}>
            <strong style={{ display: 'block', fontSize: 'var(--font-size-sm)', color: 'var(--text-primary)' }}>
              Deactivate account
            </strong>
            <span style={{ fontSize: 'var(--font-size-xs)', color: 'var(--text-secondary)' }}>
              Signs you out and disables login until you request reactivation. Past orders and records stay preserved.
            </span>
          </div>
          <Button type="button" variant="danger-outline" size="sm" onClick={onOpenDeactivate}>
            Deactivate account
          </Button>
        </div>

        <div style={{ borderTop: '1px solid var(--border-primary)', paddingTop: '12px', display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: '12px', flexWrap: 'wrap' }}>
          <div style={{ flex: '1 1 240px' }}>
            <div style={{ display: 'flex', alignItems: 'center', gap: '8px', flexWrap: 'wrap' }}>
              <strong style={{ fontSize: 'var(--font-size-sm)', color: 'var(--text-primary)' }}>
                Delete account
              </strong>
              {pendingDeletion && <Badge variant="warning">Deletion request pending review</Badge>}
            </div>
            <span style={{ display: 'block', fontSize: 'var(--font-size-xs)', color: 'var(--text-secondary)', marginTop: '2px' }}>
              Submits a permanent account deletion request for administrator review. Required order and financial records remain archived.
            </span>
          </div>
          <Button
            type="button"
            variant="danger"
            size="sm"
            disabled={Boolean(pendingDeletion)}
            onClick={onOpenDelete}
          >
            {pendingDeletion ? 'Request submitted' : 'Request deletion'}
          </Button>
        </div>
      </div>
    </section>
  );
}

export function AccountLifecycleModals({
  deactivateOpen,
  onCloseDeactivate,
  deleteOpen,
  onCloseDelete,
  onNotice,
  onDeletionRequested,
}) {
  const { logout } = useAuth();
  const navigate = useNavigate();
  const [reason, setReason] = useState('');
  const [currentPassword, setCurrentPassword] = useState('');
  const [confirmWord, setConfirmWord] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState('');

  const resetFields = () => {
    setReason('');
    setCurrentPassword('');
    setConfirmWord('');
    setError('');
  };

  const handleDeactivate = async () => {
    if (submitting) return;
    if (!currentPassword.trim()) {
      setError('Please enter your current password to confirm deactivation.');
      return;
    }
    setSubmitting(true);
    setError('');
    try {
      await accountService.deactivateAccount(reason.trim(), currentPassword);
      onCloseDeactivate?.();
      resetFields();
      await logout?.();
      navigate('/login', { replace: true });
    } catch (err) {
      const msg = err?.errors?.current_password?.[0] || err?.message || 'Unable to deactivate your account right now.';
      setError(msg);
    } finally {
      setSubmitting(false);
    }
  };

  const handleDeleteRequest = async () => {
    if (submitting) return;
    if (confirmWord.trim().toUpperCase() !== 'DELETE') {
      setError('Please type DELETE to confirm your account deletion request.');
      return;
    }
    if (!currentPassword.trim()) {
      setError('Please enter your current password to continue.');
      return;
    }
    setSubmitting(true);
    setError('');
    try {
      await accountService.requestDeletion(reason.trim(), currentPassword);
      onCloseDelete?.();
      resetFields();
      onDeletionRequested?.();
      onNotice?.('Your account deletion request has been submitted for administrator review.');
    } catch (err) {
      const msg = err?.errors?.current_password?.[0] || err?.message || 'Unable to submit your account deletion request.';
      setError(msg);
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <>
      <Modal
        open={Boolean(deactivateOpen)}
        onClose={submitting ? undefined : () => { resetFields(); onCloseDeactivate?.(); }}
        title="Deactivate account"
        size="sm"
        footer={(
          <div style={{ display: 'flex', gap: '8px', justifyContent: 'flex-end' }}>
            <Button
              type="button"
              variant="ghost"
              size="sm"
              disabled={submitting}
              onClick={() => { resetFields(); onCloseDeactivate?.(); }}
            >
              Cancel
            </Button>
            <Button
              type="button"
              variant="danger"
              size="sm"
              loading={submitting}
              onClick={handleDeactivate}
            >
              Confirm deactivation
            </Button>
          </div>
        )}
      >
        <div style={{ display: 'flex', flexDirection: 'column', gap: '12px' }}>
          <p style={{ margin: 0, fontSize: 'var(--font-size-sm)', color: 'var(--text-secondary)', lineHeight: 1.6 }}>
            Deactivating your account will sign you out and disable login access across all SALO workspaces until you request reactivation.
            Past orders, deliveries, and audit records are safely preserved.
          </p>
          <label style={{ display: 'flex', flexDirection: 'column', gap: '6px', fontSize: 'var(--font-size-xs)', color: 'var(--text-secondary)' }}>
            <span>Current password *</span>
            <input
              type="password"
              autoComplete="current-password"
              value={currentPassword}
              onChange={(e) => setCurrentPassword(e.target.value)}
              placeholder="Enter your password"
              style={INPUT_STYLE}
            />
          </label>
          <label style={{ display: 'flex', flexDirection: 'column', gap: '6px', fontSize: 'var(--font-size-xs)', color: 'var(--text-secondary)' }}>
            <span>Reason (optional)</span>
            <textarea
              rows={3}
              value={reason}
              onChange={(e) => setReason(e.target.value)}
              placeholder="Tell us why you are deactivating your account"
              style={INPUT_STYLE}
            />
          </label>
          {error && (
            <p style={{ margin: 0, fontSize: 'var(--font-size-xs)', color: 'var(--color-danger, #b91c1c)' }} role="alert">
              {error}
            </p>
          )}
        </div>
      </Modal>

      <Modal
        open={Boolean(deleteOpen)}
        onClose={submitting ? undefined : () => { resetFields(); onCloseDelete?.(); }}
        title="Request account deletion"
        size="sm"
        footer={(
          <div style={{ display: 'flex', gap: '8px', justifyContent: 'flex-end' }}>
            <Button
              type="button"
              variant="ghost"
              size="sm"
              disabled={submitting}
              onClick={() => { resetFields(); onCloseDelete?.(); }}
            >
              Cancel
            </Button>
            <Button
              type="button"
              variant="danger"
              size="sm"
              loading={submitting}
              onClick={handleDeleteRequest}
            >
              Submit deletion request
            </Button>
          </div>
        )}
      >
        <div style={{ display: 'flex', flexDirection: 'column', gap: '12px' }}>
          <p style={{ margin: 0, fontSize: 'var(--font-size-sm)', color: 'var(--text-secondary)', lineHeight: 1.6 }}>
            Account deletion requests are reviewed by a SALO administrator. Once approved, your account login is permanently disabled while required financial, order, and audit records remain archived.
          </p>
          <label style={{ display: 'flex', flexDirection: 'column', gap: '6px', fontSize: 'var(--font-size-xs)', color: 'var(--text-secondary)' }}>
            <span>Type <strong>DELETE</strong> to confirm *</span>
            <input
              type="text"
              value={confirmWord}
              onChange={(e) => setConfirmWord(e.target.value)}
              placeholder="DELETE"
              style={INPUT_STYLE}
            />
          </label>
          <label style={{ display: 'flex', flexDirection: 'column', gap: '6px', fontSize: 'var(--font-size-xs)', color: 'var(--text-secondary)' }}>
            <span>Current password *</span>
            <input
              type="password"
              autoComplete="current-password"
              value={currentPassword}
              onChange={(e) => setCurrentPassword(e.target.value)}
              placeholder="Enter your password"
              style={INPUT_STYLE}
            />
          </label>
          <label style={{ display: 'flex', flexDirection: 'column', gap: '6px', fontSize: 'var(--font-size-xs)', color: 'var(--text-secondary)' }}>
            <span>Reason for deletion (optional)</span>
            <textarea
              rows={3}
              value={reason}
              onChange={(e) => setReason(e.target.value)}
              placeholder="Optional details for the administrator"
              style={INPUT_STYLE}
            />
          </label>
          {error && (
            <p style={{ margin: 0, fontSize: 'var(--font-size-xs)', color: 'var(--color-danger, #b91c1c)' }} role="alert">
              {error}
            </p>
          )}
        </div>
      </Modal>
    </>
  );
}
