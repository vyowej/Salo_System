/**
 * SALO — Shared Password Policy (mirrors backend PasswordPolicy.php)
 */

export const COMMON_PASSWORDS = new Set([
  'password',
  'password1',
  'password123',
  'passw0rd',
  'p@ssw0rd',
  'p@ssword1',
  '12345678',
  '123456789',
  '1234567890',
  'qwerty123',
  'qwertyuiop',
  'admin123',
  'welcome123',
  'letmein123',
  'iloveyou',
  'abc12345',
  '1234qwer',
  'changeme',
  'default123',
  'monkey123',
  'dragon123',
  'salo1234',
  'salo@123',
]);

export function evaluatePasswordPolicy(password = '') {
  const pw = String(password || '');
  const checks = [
    { key: 'length', label: 'At least 8 characters', passed: pw.length >= 8 },
  ];

  const passedCount = checks.filter((c) => c.passed).length;
  const isValid = checks.every((c) => c.passed);

  let strengthLabel;
  let strengthLevel;
  if (pw.length === 0) {
    strengthLabel = '';
    strengthLevel = 0;
  } else if (passedCount <= 3) {
    strengthLabel = 'Weak';
    strengthLevel = 1;
  } else if (passedCount <= 5) {
    strengthLabel = 'Fair';
    strengthLevel = 2;
  } else if (!isValid || pw.length < 10) {
    strengthLabel = 'Good';
    strengthLevel = 3;
  } else {
    strengthLabel = 'Strong';
    strengthLevel = 4;
  }

  return {
    checks,
    passedCount,
    isValid,
    strengthLabel,
    strengthLevel,
    containsUsername,
    containsEmail,
    isCommon,
  };
}

export function getPasswordPolicyError(password = '', context = {}) {
  const pw = String(password || '');
  if (!pw) return 'Password is required.';
  const result = evaluatePasswordPolicy(pw, context);
  if (result.isValid) return null;
  if (result.containsUsername) return 'Password must not contain your username.';
  if (result.containsEmail) return 'Password must not contain your email address.';
  if (result.isCommon) return 'Password is too common. Please choose a stronger password.';
  const firstFailed = result.checks.find((c) => !c.passed);
  return firstFailed ? `Password requirement not met: ${firstFailed.label}.` : 'Password does not meet security requirements.';
}
