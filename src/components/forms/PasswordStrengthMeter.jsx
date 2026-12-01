import { evaluatePasswordPolicy } from '../../utils/passwordPolicy';
import './PasswordStrengthMeter.css';

const SHORT_NEEDED_LABELS = {
  length: '8+ characters',
  uppercase: 'uppercase letter',
  lowercase: 'lowercase letter',
  number: 'number',
  special: 'symbol',
  noPersonal: 'avoid username/email',
  notCommon: 'less common password',
};

export default function PasswordStrengthMeter({ password = '', username = '', email = '' }) {
  const { checks, isValid, strengthLabel, strengthLevel } = evaluatePasswordPolicy(password, {
    username,
    email,
  });

  if (!password) {
    return (
      <div className="pw-meter" aria-live="polite">
        <p className="pw-meter__hint">
          Use at least 8 characters with upper &amp; lowercase letters, a number, and a symbol.
        </p>
      </div>
    );
  }

  const missingLabels = checks
    .filter((item) => !item.passed)
    .map((item) => SHORT_NEEDED_LABELS[item.key] || item.label);

  return (
    <div className="pw-meter" aria-live="polite">
      <div className="pw-meter__bar-row">
        <div className="pw-meter__segments" aria-label={`Password strength: ${strengthLabel}`}>
          {[1, 2, 3, 4].map((seg) => (
            <span
              key={seg}
              className={`pw-meter__seg ${strengthLevel >= seg ? `is-level-${strengthLevel}` : ''}`}
            />
          ))}
        </div>
        <span className={`pw-meter__label is-level-${strengthLevel}`}>{strengthLabel}</span>
      </div>
      {!isValid && missingLabels.length > 0 && (
        <p className="pw-meter__missing">
          Needed: {missingLabels.join(' · ')}
        </p>
      )}
    </div>
  );
}
