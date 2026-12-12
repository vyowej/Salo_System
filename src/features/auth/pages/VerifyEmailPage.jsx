import { useEffect, useRef, useState } from 'react';
import { Navigate, useLocation, useNavigate } from 'react-router-dom';
import AuthLayout from '../../../layouts/AuthLayout';
import { Input } from '../../../components/forms';
import Button from '../../../components/common/Button';
import { LoadingSpinner } from '../../../components/feedback';
import { useAuth } from '../../../hooks/useAuth';
import authService, { getWorkspaceHomePath } from '../../../services/authService';
import otpService from '../../../services/otpService';
import './ForgotPasswordPage.css';

const OTP_LENGTH = 6;

function maskEmail(email) {
  const trimmed = String(email || '').trim();
  if (!trimmed.includes('@')) return trimmed;
  const [local, domain] = trimmed.split('@');
  if (local.length <= 1) return `${local}***@${domain}`;
  if (local.length === 2) return `${local[0]}***${local[1]}@${domain}`;
  const stars = '*'.repeat(Math.min(5, Math.max(3, local.length - 2)));
  return `${local[0]}${stars}${local[local.length - 1]}@${domain}`;
}

export default function VerifyEmailPage() {
  const location = useLocation();
  const navigate = useNavigate();
  const { user, isAuthenticated, loading: authLoading, refreshUser, logout } = useAuth();

  const initialOtp = location.state?.otp ?? null;

  const [otpDigits, setOtpDigits] = useState(() => Array(OTP_LENGTH).fill(''));
  const [maskedEmail, setMaskedEmail] = useState(() =>
    initialOtp?.masked_email || maskEmail(user?.email || ''),
  );
  const [cooldown, setCooldown] = useState(() =>
    initialOtp?.sent ? Number(initialOtp.cooldown_seconds) || 60 : 0,
  );
  const [verifying, setVerifying] = useState(false);
  const [resending, setResending] = useState(false);
  const [error, setError] = useState(null);
  const [infoNotice, setInfoNotice] = useState(null);

  // Inline "fix mistyped email" mode (only available while unverified)
  const [editingEmail, setEditingEmail] = useState(false);
  const [newEmail, setNewEmail] = useState('');
  const [updatingEmail, setUpdatingEmail] = useState(false);

  const otpInputRefs = useRef([]);
  const autoSentRef = useRef(Boolean(initialOtp?.sent));

  useEffect(() => {
    if (user?.email) {
      setMaskedEmail(maskEmail(user.email));
    }
  }, [user?.email]);

  useEffect(() => {
    if (cooldown <= 0) return undefined;
    const timer = window.setInterval(() => {
      setCooldown((prev) => (prev <= 1 ? 0 : prev - 1));
    }, 1000);
    return () => window.clearInterval(timer);
  }, [cooldown]);

  // If an unverified user returns via Login or refresh without a freshly dispatched OTP, auto-send one
  useEffect(() => {
    if (authLoading || !isAuthenticated || !user?.email || user?.email_verified_at) return;
    if (autoSentRef.current) {
      window.setTimeout(() => otpInputRefs.current[0]?.focus(), 60);
      return;
    }
    autoSentRef.current = true;

    let cancelled = false;
    (async () => {
      try {
        const res = await otpService.sendOtp({
          email: user.email,
          purpose: 'email_verification',
        });
        if (!cancelled) {
          setCooldown(Number(res?.cooldown_seconds) || 60);
          otpInputRefs.current[0]?.focus();
        }
      } catch (err) {
        if (!cancelled) {
          // If a code was just sent (cooldown active), keep the user on the OTP boxes without an error alarm
          const msg = String(err?.message || '');
          const match = msg.match(/wait\s+(\d+)\s+second/i);
          if (match) {
            setCooldown(Number(match[1]) || 30);
          } else if (msg) {
            setError(msg);
          }
          otpInputRefs.current[0]?.focus();
        }
      }
    })();

    return () => {
      cancelled = true;
    };
  }, [authLoading, isAuthenticated, user?.email, user?.email_verified_at]);

  if (authLoading) {
    return (
      <div style={{ minHeight: '100vh', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
        <LoadingSpinner size="lg" label="Loading..." />
      </div>
    );
  }

  if (!isAuthenticated) {
    return <Navigate to="/login" replace />;
  }

  if (user?.email_verified_at) {
    return <Navigate to={getWorkspaceHomePath(user.role)} replace />;
  }

  const otpCode = otpDigits.join('');

  const handleOtpChange = (index, rawValue) => {
    const digitsOnly = rawValue.replace(/\D/g, '');
    if (!digitsOnly) {
      setOtpDigits((prev) => {
        const next = [...prev];
        next[index] = '';
        return next;
      });
      if (error) setError(null);
      return;
    }

    if (digitsOnly.length > 1) {
      const next = [...otpDigits];
      for (let i = 0; i < digitsOnly.length && index + i < OTP_LENGTH; i++) {
        next[index + i] = digitsOnly[i];
      }
      setOtpDigits(next);
      const focusIdx = Math.min(OTP_LENGTH - 1, index + digitsOnly.length);
      otpInputRefs.current[focusIdx]?.focus();
      if (error) setError(null);
      return;
    }

    setOtpDigits((prev) => {
      const next = [...prev];
      next[index] = digitsOnly;
      return next;
    });
    if (index < OTP_LENGTH - 1) {
      otpInputRefs.current[index + 1]?.focus();
    }
    if (error) setError(null);
  };

  const handleOtpKeyDown = (index, e) => {
    if (e.key === 'Backspace' && !otpDigits[index] && index > 0) {
      otpInputRefs.current[index - 1]?.focus();
    } else if (e.key === 'ArrowLeft' && index > 0) {
      otpInputRefs.current[index - 1]?.focus();
    } else if (e.key === 'ArrowRight' && index < OTP_LENGTH - 1) {
      otpInputRefs.current[index + 1]?.focus();
    }
  };

  const handleOtpPaste = (e) => {
    const pasted = (e.clipboardData?.getData('text') || '').replace(/\D/g, '').slice(0, OTP_LENGTH);
    if (!pasted) return;
    e.preventDefault();
    const next = Array(OTP_LENGTH).fill('');
    for (let i = 0; i < pasted.length; i++) {
      next[i] = pasted[i];
    }
    setOtpDigits(next);
    const focusIdx = Math.min(OTP_LENGTH - 1, pasted.length);
    otpInputRefs.current[focusIdx]?.focus();
    if (error) setError(null);
  };

  const handleVerify = async (e) => {
    e.preventDefault();
    setError(null);
    setInfoNotice(null);

    if (otpCode.length !== OTP_LENGTH) {
      setError('Please enter all 6 digits of your verification code.');
      return;
    }

    setVerifying(true);
    try {
      await otpService.verifyOtp({
        email: user.email,
        purpose: 'email_verification',
        code: otpCode,
      });
      const updatedUser = await refreshUser();
      navigate(getWorkspaceHomePath(updatedUser?.role || user.role), {
        replace: true,
        state: { newlyRegistered: Boolean(location.state?.newlyRegistered) },
      });
    } catch (err) {
      setError(err?.message || 'Invalid or expired verification code. Please try again.');
    } finally {
      setVerifying(false);
    }
  };

  const handleResend = async () => {
    setError(null);
    setInfoNotice(null);
    setResending(true);
    try {
      const res = await otpService.sendOtp({
        email: user.email,
        purpose: 'email_verification',
      });
      setCooldown(Number(res?.cooldown_seconds) || 60);
      setOtpDigits(Array(OTP_LENGTH).fill(''));
      setInfoNotice('A new 6-digit verification code has been sent to your email.');
      window.setTimeout(() => otpInputRefs.current[0]?.focus(), 60);
    } catch (err) {
      setError(err?.message || 'Could not resend verification code. Please try again.');
    } finally {
      setResending(false);
    }
  };

  const handleUpdateEmail = async (e) => {
    e.preventDefault();
    const trimmed = newEmail.trim();
    if (!trimmed || !trimmed.includes('@')) {
      setError('Please enter a valid email address.');
      return;
    }
    setError(null);
    setInfoNotice(null);
    setUpdatingEmail(true);
    try {
      const res = await authService.updateUnverifiedEmail(trimmed);
      await refreshUser();
      setMaskedEmail(res?.otp?.masked_email || maskEmail(trimmed));
      setCooldown(Number(res?.otp?.cooldown_seconds) || 60);
      setOtpDigits(Array(OTP_LENGTH).fill(''));
      setEditingEmail(false);
      setNewEmail('');
      setInfoNotice(`Email updated! A new 6-digit code was sent to ${res?.otp?.masked_email || maskEmail(trimmed)}.`);
      window.setTimeout(() => otpInputRefs.current[0]?.focus(), 60);
    } catch (err) {
      setError(err?.message || 'Could not update email address.');
    } finally {
      setUpdatingEmail(false);
    }
  };

  const handleSignOut = async () => {
    await logout();
    navigate('/login', { replace: true });
  };

  return (
    <AuthLayout maxWidth={440}>
      <div className="auth-header">
        <h1 className="auth-title">Verify your email</h1>
        <p className="auth-subtitle">
          One last step — confirm your email address to activate your SALO account
        </p>
      </div>

      {error && (
        <div className="auth-error-banner" role="alert">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
            <circle cx="12" cy="12" r="10" />
            <line x1="12" y1="8" x2="12" y2="12" />
            <line x1="12" y1="16" x2="12.01" y2="16" />
          </svg>
          <span>{error}</span>
        </div>
      )}

      {infoNotice && (
        <div className="fp-notice fp-notice--verified" role="status">
          <svg className="fp-notice-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" aria-hidden="true">
            <polyline points="20 6 9 17 4 12" />
          </svg>
          <span>{infoNotice}</span>
        </div>
      )}

      {editingEmail ? (
        <form className="auth-form" onSubmit={handleUpdateEmail} noValidate>
          <Input
            id="verify-new-email"
            type="email"
            label="Correct Email Address"
            placeholder="e.g. cassidy@gmail.com"
            value={newEmail}
            onChange={(e) => {
              setNewEmail(e.target.value);
              if (error) setError(null);
            }}
            required
            autoFocus
            helper="We will update your account email and send a fresh 6-digit code."
          />

          <div style={{ display: 'flex', gap: 'var(--space-2)', marginTop: 'var(--space-2)' }}>
            <Button
              type="button"
              variant="outline"
              size="md"
              fullWidth
              onClick={() => {
                setEditingEmail(false);
                setError(null);
              }}
            >
              Cancel
            </Button>
            <Button
              type="submit"
              variant="primary"
              size="md"
              fullWidth
              loading={updatingEmail}
            >
              Save &amp; Send Code
            </Button>
          </div>
        </form>
      ) : (
        <form className="auth-form" onSubmit={handleVerify} noValidate>
          <div className="fp-notice" role="status">
            <svg className="fp-notice-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
              <rect x="2" y="4" width="20" height="16" rx="2" />
              <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7" />
            </svg>
            <span>
              We sent a 6-digit verification code to{' '}
              <span className="fp-masked-email">{maskedEmail}</span>. Please check your inbox or spam folder.
            </span>
          </div>

          <label className="fp-otp-label" htmlFor="ve-otp-0">
            Enter 6-Digit Verification Code
          </label>

          <div className="fp-otp-grid" onPaste={handleOtpPaste}>
            {otpDigits.map((digit, idx) => (
              <input
                key={idx}
                id={`ve-otp-${idx}`}
                ref={(el) => { otpInputRefs.current[idx] = el; }}
                type="text"
                inputMode="numeric"
                autoComplete={idx === 0 ? 'one-time-code' : 'off'}
                maxLength={1}
                aria-label={`Digit ${idx + 1}`}
                className={`fp-otp-box${digit ? ' fp-otp-box--filled' : ''}`}
                value={digit}
                onChange={(e) => handleOtpChange(idx, e.target.value)}
                onKeyDown={(e) => handleOtpKeyDown(idx, e)}
              />
            ))}
          </div>

          <Button
            type="submit"
            variant="primary"
            size="lg"
            fullWidth
            loading={verifying}
            disabled={otpCode.length !== OTP_LENGTH}
          >
            Verify &amp; Continue
          </Button>

          <div className="fp-otp-meta">
            <button
              type="button"
              className="fp-resend-btn"
              disabled={cooldown > 0 || resending}
              onClick={handleResend}
            >
              {resending
                ? 'Sending…'
                : cooldown > 0
                  ? `Resend code in ${cooldown}s`
                  : 'Resend code'}
            </button>

            <button
              type="button"
              className="fp-switch-link"
              onClick={() => {
                setNewEmail(user?.email || '');
                setEditingEmail(true);
                setError(null);
              }}
            >
              Wrong email? Edit email
            </button>
          </div>

          <div className="auth-footer-prompt" style={{ marginTop: 'var(--space-4)', paddingTop: 'var(--space-4)' }}>
            <button
              type="button"
              className="auth-link"
              onClick={handleSignOut}
              style={{ background: 'none', border: 'none', cursor: 'pointer', fontWeight: 'var(--font-weight-semibold)' }}
            >
              Sign out &amp; use another account
            </button>
          </div>
        </form>
      )}
    </AuthLayout>
  );
}
