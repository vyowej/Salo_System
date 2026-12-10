import { useEffect, useState } from 'react';
import Button from '../../../components/common/Button';
import { Input, Textarea, Select, FormGroup, Label, HelperText } from '../../../components/forms';
import otpService from '../../../services/otpService';
import {
  BUSINESS_TYPES,
  CUISINE_CATEGORIES,
} from '../constants/applicationDefaults';

const MAX_DESC_LENGTH = 500;

export default function BusinessInformationStep({
  data,
  onChange,
  emailVerification = {},
  onEmailVerificationChange,
  currentUser = null,
  errors = {},
}) {
  const accountEmail = (currentUser?.email || '').trim();
  const [otpSent, setOtpSent] = useState(false);
  const [otpCode, setOtpCode] = useState('');
  const [otpBusy, setOtpBusy] = useState(false);
  const [otpError, setOtpError] = useState(null);
  const [otpSuccess, setOtpSuccess] = useState(null);
  const [cooldown, setCooldown] = useState(0);

  const handleChange = (field, value) => {
    onChange?.({
      ...data,
      [field]: value,
    });
  };

  useEffect(() => {
    if (cooldown <= 0) return undefined;
    const timer = setInterval(() => {
      setCooldown((prev) => (prev <= 1 ? 0 : prev - 1));
    }, 1000);
    return () => clearInterval(timer);
  }, [cooldown]);

  // Pre-fill business email from verified account email
  useEffect(() => {
    if (accountEmail && !data.businessEmail) {
      handleChange('businessEmail', accountEmail);
      onEmailVerificationChange?.({
        email: accountEmail,
        isSameAsAccount: true,
        isVerified: true,
        verifiedEmail: accountEmail,
        verifiedAt: new Date().toISOString(),
      });
    }
  }, [accountEmail]); // eslint-disable-line react-hooks/exhaustive-deps

  const currentEmail = (data.businessEmail || '').trim();
  const isSameAsAccount = Boolean(accountEmail) && currentEmail.toLowerCase() === accountEmail.toLowerCase();
  const isVerified = isSameAsAccount || (
    Boolean(emailVerification?.isVerified)
    && (emailVerification?.verifiedEmail || '').trim().toLowerCase() === currentEmail.toLowerCase()
  );

  const handleBusinessEmailChange = (nextEmail) => {
    handleChange('businessEmail', nextEmail);
    setOtpError(null);
    setOtpSuccess(null);
    const trimmed = nextEmail.trim();
    const matchesAccount = Boolean(accountEmail) && trimmed.toLowerCase() === accountEmail.toLowerCase();
    if (matchesAccount) {
      setOtpSent(false);
      setOtpCode('');
      onEmailVerificationChange?.({
        email: trimmed,
        isSameAsAccount: true,
        isVerified: true,
        verifiedEmail: trimmed,
        verifiedAt: new Date().toISOString(),
      });
    } else {
      const stillVerified = Boolean(emailVerification?.isVerified)
        && (emailVerification?.verifiedEmail || '').trim().toLowerCase() === trimmed.toLowerCase();
      onEmailVerificationChange?.({
        email: trimmed,
        isSameAsAccount: false,
        isVerified: stillVerified,
        verifiedEmail: stillVerified ? trimmed : '',
        verifiedAt: stillVerified ? emailVerification?.verifiedAt : null,
      });
    }
  };

  const handleSendOtp = async () => {
    if (!currentEmail || !currentEmail.includes('@')) {
      setOtpError('Please enter a valid business email address first.');
      return;
    }
    setOtpBusy(true);
    setOtpError(null);
    setOtpSuccess(null);
    try {
      const res = await otpService.sendOtp({ email: currentEmail, purpose: 'restaurant_application' });
      setOtpSent(true);
      setCooldown(res?.cooldown_seconds || 60);
      setOtpSuccess(`Verification code sent to ${currentEmail}.`);
    } catch (err) {
      setOtpError(err?.message || 'Unable to send verification code.');
    } finally {
      setOtpBusy(false);
    }
  };

  const handleVerifyOtp = async () => {
    const code = otpCode.trim();
    if (code.length < 4) {
      setOtpError('Please enter the 6-digit verification code.');
      return;
    }
    setOtpBusy(true);
    setOtpError(null);
    try {
      const res = await otpService.verifyOtp({
        email: currentEmail,
        purpose: 'restaurant_application',
        code,
      });
      setOtpSent(false);
      setOtpCode('');
      setOtpSuccess('Business email verified.');
      onEmailVerificationChange?.({
        email: currentEmail,
        isSameAsAccount: false,
        isVerified: true,
        verifiedEmail: currentEmail,
        verifiedAt: res?.verified_at || new Date().toISOString(),
      });
    } catch (err) {
      setOtpError(err?.message || 'Invalid verification code.');
    } finally {
      setOtpBusy(false);
    }
  };

  const descLength = (data.description || '').length;

  return (
    <div className="wizard-step-container">
      <div className="wizard-step-header">
        <h2 className="wizard-step-heading">Business &amp; Restaurant Information</h2>
        <p className="wizard-step-subheading">
          Provide your restaurant details, business email, and store location.
        </p>
      </div>

      <div className="wizard-form-grid">
        <div className="grid-cols-2">
          <Input
            id="biz-restaurant-name"
            label="Business / Restaurant Name"
            placeholder="e.g. Barrio Fiesta Bistro"
            value={data.restaurantName || ''}
            onChange={(e) => handleChange('restaurantName', e.target.value)}
            error={errors.restaurantName}
            required
          />

          <Select
            id="biz-type"
            label="Business Type"
            value={data.businessType || BUSINESS_TYPES[0]}
            onChange={(e) => handleChange('businessType', e.target.value)}
            required
          >
            {BUSINESS_TYPES.map((type) => (
              <option key={type} value={type}>
                {type}
              </option>
            ))}
          </Select>
        </div>

        <div className="grid-cols-2">
          <Select
            id="biz-cuisine"
            label="Primary Cuisine Category"
            value={data.cuisineType || CUISINE_CATEGORIES[0]}
            onChange={(e) => handleChange('cuisineType', e.target.value)}
            required
          >
            {CUISINE_CATEGORIES.map((cuisine) => (
              <option key={cuisine} value={cuisine}>
                {cuisine}
              </option>
            ))}
          </Select>

          <Input
            id="biz-phone"
            type="tel"
            label="Business Contact Number"
            placeholder="e.g. 0917-123-4567"
            value={data.businessPhone || ''}
            onChange={(e) => handleChange('businessPhone', e.target.value)}
            error={errors.businessPhone}
            required
          />
        </div>

        {/* Business Email with inline OTP only when changed from verified account email */}
        <div>
          <div style={{ display: 'flex', gap: '8px', alignItems: 'flex-end' }}>
            <div style={{ flex: 1 }}>
              <Input
                id="biz-email"
                type="email"
                label={(
                  <>
                    Business Email{' '}
                    {isVerified && (
                      <span style={{ color: '#16a34a', fontSize: 12, fontWeight: 600, marginLeft: 6 }}>
                        ✓ Verified
                      </span>
                    )}
                  </>
                )}
                placeholder="e.g. orders@myrestaurant.com"
                value={data.businessEmail || ''}
                onChange={(e) => handleBusinessEmailChange(e.target.value)}
                error={errors.verification || otpError}
                required
                helper={
                  isSameAsAccount
                    ? 'Using your verified SALO account email — no OTP needed.'
                    : isVerified
                    ? 'Alternative business email verified.'
                    : 'Different from your account email — verify with OTP below.'
                }
              />
            </div>

            {!isVerified && (
              <Button
                type="button"
                variant="outline"
                size="md"
                onClick={handleSendOtp}
                disabled={otpBusy || cooldown > 0 || !currentEmail.includes('@')}
                style={{ height: 42, whiteSpace: 'nowrap', marginBottom: 22 }}
              >
                {cooldown > 0 ? `Resend (${cooldown}s)` : otpSent ? 'Resend OTP' : 'Send OTP'}
              </Button>
            )}
          </div>

          {otpSent && !isVerified && (
            <div style={{ display: 'flex', gap: '8px', alignItems: 'flex-end', marginTop: '8px' }}>
              <div style={{ flex: 1, maxWidth: 260 }}>
                <Input
                  id="biz-email-otp"
                  label="6-Digit Verification Code"
                  placeholder="Enter 6-digit OTP"
                  value={otpCode}
                  onChange={(e) => setOtpCode(e.target.value.replace(/\D/g, '').slice(0, 6))}
                  inputMode="numeric"
                  maxLength={6}
                />
              </div>
              <Button
                type="button"
                variant="primary"
                size="md"
                onClick={handleVerifyOtp}
                disabled={otpBusy || otpCode.length < 4}
                style={{ height: 42 }}
              >
                {otpBusy ? 'Verifying...' : 'Verify Email'}
              </Button>
            </div>
          )}

          {otpSuccess && (
            <p style={{ margin: '6px 0 0', fontSize: 12, color: '#16a34a' }} role="status">
              {otpSuccess}
            </p>
          )}
        </div>

        <FormGroup>
          <div className="textarea-header-row">
            <Label htmlFor="biz-description">Restaurant Description (Optional)</Label>
            <span className={`char-counter ${descLength > MAX_DESC_LENGTH ? 'limit-exceeded' : ''}`}>
              {descLength} / {MAX_DESC_LENGTH}
            </span>
          </div>
          <Textarea
            id="biz-description"
            rows={3}
            placeholder="Share what makes your kitchen special..."
            value={data.description || ''}
            onChange={(e) => handleChange('description', e.target.value.slice(0, MAX_DESC_LENGTH))}
            error={errors.description}
          />
        </FormGroup>
      </div>
    </div>
  );
}
