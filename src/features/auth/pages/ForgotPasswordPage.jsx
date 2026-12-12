import { useEffect, useRef, useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import AuthLayout from '../../../layouts/AuthLayout';
import { Input, PasswordField, PasswordStrengthMeter } from '../../../components/forms';
import Button from '../../../components/common/Button';
import authService from '../../../services/authService';
import { useAuth } from '../../../hooks/useAuth';
import { getPasswordPolicyError } from '../../../utils/passwordPolicy';
import './ForgotPasswordPage.css';

const OTP_LENGTH = 6;

function maskIdentifierFallback(value) {
  const trimmed = String(value || '').trim();
  if (!trimmed.includes('@')) return 'your registered email';
  const [local, domain] = trimmed.split('@');
  if (local.length <= 1) return `${local}***@${domain}`;
  if (local.length === 2) return `${local[0]}***${local[1]}@${domain}`;
  const stars = '*'.repeat(Math.min(5, Math.max(3, local.length - 2)));
  return `${local[0]}${stars}${local[local.length - 1]}@${domain}`;
}

export default function ForgotPasswordPage() {
  const location = useLocation();
  const navigate = useNavigate();
  const { user } = useAuth();

  const initialIdentifier = String(
    location.state?.identifier || user?.email || '',
  ).trim();

  // Steps: 'request' | 'otp' | 'reset' | 'done'
  const [step, setStep] = useState(initialIdentifier ? 'otp' : 'request');
  const [identifier, setIdentifier] = useState(initialIdentifier);
  const [maskedEmail, setMaskedEmail] = useState(
    initialIdentifier ? maskIdentifierFallback(initialIdentifier) : '',
  );
  const [resolvedEmail, setResolvedEmail] = useState('');
  const [resetToken, setResetToken] = useState('');

  const [otpDigits, setOtpDigits] = useState(() => Array(OTP_LENGTH).fill(''));
  const [cooldown, setCooldown] = useState(0);
  const [sendingInitial, setSendingInitial] = useState(Boolean(initialIdentifier));
  const [loading, setLoading] = useState(false);
  const [resending, setResending] = useState(false);
  const [error, setError] = useState(null);

  const [password, setPassword] = useState('');
  const [passwordConfirmation, setPasswordConfirmation] = useState('');
  const [passwordResetKey, setPasswordResetKey] = useState(0);

  const otpInputRefs = useRef([]);
  const autoSentRef = useRef(false);

  // Countdown timer for Resend Code
  useEffect(() => {
    if (cooldown <= 0) return undefined;
    const timer = window.setInterval(() => {
      setCooldown((prev) => (prev <= 1 ? 0 : prev - 1));
    }, 1000);
    return () => window.clearInterval(timer);
  }, [cooldown]);

  const sendOtpCode = async (targetIdentifier, { isResend = false } = {}) => {
    const clean = String(targetIdentifier || '').trim();
    if (!clean) {
      setError('Please enter your email address or username.');
      return false;
    }

    setError(null);
    if (isResend) {
      setResending(true);
    } else {
      setLoading(true);
    }

    try {
      const res = await authService.requestPasswordReset(clean);
      const data = res?.data || res || {};
      setMaskedEmail(data.masked_email || maskIdentifierFallback(clean));
      setCooldown(Number(data.cooldown_seconds) || 60);
      setOtpDigits(Array(OTP_LENGTH).fill(''));
      setStep('otp');
      window.setTimeout(() => {
        otpInputRefs.current[0]?.focus();
      }, 60);
      return true;
    } catch (err) {
      setError(err?.message || 'Could not send verification code. Please try again.');
      if (!isResend && step === 'otp') {
        setStep('request');
      }
      return false;
    } finally {
      setLoading(false);
      setResending(false);
      setSendingInitial(false);
    }
  };

  // Auto-send OTP immediately when the user already provided their email/username on Login
  useEffect(() => {
    if (!initialIdentifier || autoSentRef.current) return;
    autoSentRef.current = true;
    sendOtpCode(initialIdentifier);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [initialIdentifier]);

  const handleRequestSubmit = async (e) => {
    e.preventDefault();
    await sendOtpCode(identifier);
  };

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

  const otpCode = otpDigits.join('');

  const handleVerifyOtp = async (e) => {
    e.preventDefault();
    setError(null);

    if (otpCode.length !== OTP_LENGTH) {
      setError('Please enter all 6 digits of your verification code.');
      return;
    }

    setLoading(true);
    try {
      const res = await authService.verifyPasswordResetOtp({
        email: identifier.trim(),
        otp: otpCode,
      });
      const data = res?.data || res || {};
      setResetToken(data.reset_token || '');
      setResolvedEmail(data.email || identifier.trim());
      if (data.masked_email) setMaskedEmail(data.masked_email);
      setStep('reset');
    } catch (err) {
      setError(err?.message || 'Invalid or expired verification code. Please try again.');
    } finally {
      setLoading(false);
    }
  };

  const handleResetPassword = async (e) => {
    e.preventDefault();
    setPasswordResetKey((prev) => prev + 1);
    setError(null);

    const targetEmail = resolvedEmail || identifier.trim();
    const pwPolicyErr = getPasswordPolicyError(password, { email: targetEmail });
    if (pwPolicyErr) {
      setError(pwPolicyErr);
      return;
    }
    if (password !== passwordConfirmation) {
      setError('Password confirmation does not match.');
      return;
    }

    setLoading(true);
    try {
      await authService.resetPassword({
        token: resetToken,
        email: targetEmail,
        password,
        password_confirmation: passwordConfirmation,
      });
      setStep('done');
    } catch (err) {
      setError(err?.message || 'Failed to reset password. Please request a new code.');
    } finally {
      setLoading(false);
    }
  };

  const headerTitle =
    step === 'otp'
      ? 'Verify your code'
      : step === 'reset'
        ? 'Create new password'
        : step === 'done'
          ? 'Password updated'
          : 'Reset your password';

  const headerSubtitle =
    step === 'otp'
      ? 'Enter the 6-digit code sent to your email to continue'
      : step === 'reset'
        ? 'Choose a strong new password for your SALO account'
        : step === 'done'
          ? 'You can now sign in with your new password'
          : 'Enter your email address or username to receive a 6-digit verification code';

  return (
    <AuthLayout maxWidth={440}>
      <div className="auth-header">
        <h1 className="auth-title">{headerTitle}</h1>
        <p className="auth-subtitle">{headerSubtitle}</p>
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

      {step === 'request' && (
        <form className="auth-form" onSubmit={handleRequestSubmit} noValidate>
          <Input
            id="forgot-email"
            type="text"
            label="Email Address or Username"
            placeholder="e.g. maria@gmail.com or maria_salo"
            value={identifier}
            onChange={(e) => {
              setIdentifier(e.target.value);
              if (error) setError(null);
            }}
            required
            autoFocus
            helper="We will send a 6-digit verification code to your registered email."
          />

          <Button
            type="submit"
            variant="primary"
            size="lg"
            fullWidth
            loading={loading}
            style={{ marginTop: 'var(--space-2)' }}
          >
            Send Verification Code
          </Button>

          <div className="auth-footer-prompt" style={{ marginTop: 'var(--space-4)', paddingTop: 'var(--space-4)' }}>
            Remember your password?{' '}
            <Link to="/login" className="auth-link" style={{ fontWeight: 'var(--font-weight-semibold)' }}>
              Sign in
            </Link>
          </div>
        </form>
      )}

      {step === 'otp' && (
        sendingInitial ? (
          <div className="fp-sending-state">
            Sending verification code to <strong className="fp-masked-email">{maskedEmail}</strong>…
          </div>
        ) : (
          <form className="auth-form" onSubmit={handleVerifyOtp} noValidate>
            <div className="fp-notice" role="status">
              <svg className="fp-notice-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                <rect x="2" y="4" width="20" height="16" rx="2" />
                <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7" />
              </svg>
              <span>
                We sent a 6-digit code to <span className="fp-masked-email">{maskedEmail}</span>. Please check your inbox or spam folder.
              </span>
            </div>

            <label className="fp-otp-label" htmlFor="fp-otp-0">
              Enter 6-Digit Verification Code
            </label>

            <div className="fp-otp-grid" onPaste={handleOtpPaste}>
              {otpDigits.map((digit, idx) => (
                <input
                  key={idx}
                  id={`fp-otp-${idx}`}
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
              loading={loading}
              disabled={otpCode.length !== OTP_LENGTH}
            >
              Verify Code
            </Button>

            <div className="fp-otp-meta">
              <button
                type="button"
                className="fp-resend-btn"
                disabled={cooldown > 0 || resending}
                onClick={() => sendOtpCode(identifier, { isResend: true })}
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
                  setStep('request');
                  setError(null);
                  setOtpDigits(Array(OTP_LENGTH).fill(''));
                }}
              >
                Use another account
              </button>
            </div>

            <div className="auth-footer-prompt" style={{ marginTop: 'var(--space-4)', paddingTop: 'var(--space-4)' }}>
              <Link to="/login" className="auth-link" style={{ fontWeight: 'var(--font-weight-semibold)' }}>
                Back to Sign In
              </Link>
            </div>
          </form>
        )
      )}

      {step === 'reset' && (
        <form className="auth-form" onSubmit={handleResetPassword} noValidate>
          <div className="fp-notice fp-notice--verified" role="status">
            <svg className="fp-notice-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" aria-hidden="true">
              <polyline points="20 6 9 17 4 12" />
            </svg>
            <span>
              OTP verified for <span className="fp-masked-email">{maskedEmail}</span>. You can now set your new password.
            </span>
          </div>

          <PasswordField
            id="fp-new-password"
            name="password"
            label="New Password"
            placeholder="Min. 8 characters"
            value={password}
            onChange={(e) => {
              setPassword(e.target.value);
              if (error) setError(null);
            }}
            required
            autoComplete="new-password"
            resetKey={passwordResetKey}
          />

          <PasswordStrengthMeter
            password={password}
            email={resolvedEmail || identifier}
          />

          <PasswordField
            id="fp-confirm-password"
            name="passwordConfirmation"
            label="Confirm New Password"
            placeholder="Repeat new password"
            value={passwordConfirmation}
            onChange={(e) => {
              setPasswordConfirmation(e.target.value);
              if (error) setError(null);
            }}
            required
            autoComplete="new-password"
            resetKey={passwordResetKey}
          />

          <Button
            type="submit"
            variant="primary"
            size="lg"
            fullWidth
            loading={loading}
            style={{ marginTop: 'var(--space-2)' }}
          >
            Update Password
          </Button>
        </form>
      )}

      {step === 'done' && (
        <div style={{ textAlign: 'center', padding: 'var(--space-4) 0' }}>
          <div style={{
            width: 56,
            height: 56,
            borderRadius: '50%',
            background: 'var(--status-success-bg)',
            color: 'var(--status-success-text)',
            display: 'flex',
            alignItems: 'center',
            justifyContent: 'center',
            margin: '0 auto var(--space-4)',
          }}>
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
              <polyline points="20 6 9 17 4 12" />
            </svg>
          </div>

          <h3 style={{ fontSize: 'var(--font-size-md)', fontWeight: 600, marginBottom: 'var(--space-2)' }}>
            Password updated
          </h3>
          <p style={{ fontSize: 'var(--font-size-sm)', color: 'var(--text-secondary)', lineHeight: 1.5, marginBottom: 'var(--space-6)' }}>
            Your password has been changed successfully. You can now sign in with your new credentials.
          </p>

          <Button
            variant="primary"
            fullWidth
            size="lg"
            onClick={() => navigate('/login')}
          >
            Sign In Now
          </Button>
        </div>
      )}
    </AuthLayout>
  );
}
