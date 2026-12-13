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

export function evaluatePasswordPolicy(password = '', context = {}) {
  const pw = String(password || '');
  const lowerPw = pw.toLowerCase();
  const username = String(context?.username || '').trim().toLowerCase();
  const email = String(context?.email || '').trim().toLowerCase();
  const emailLocal = email.includes('@') ? email.split('@')[0] : '';

  const checks = [
    { key: 'length', label: 'At least 8 characters', passed: pw.length >= 8 },
    { key: 'uppercase', label: 'At least one uppercase letter', passed: /[A-Z]/.test(pw) },
    { key: 'lowercase', label: 'At least one lowercase letter', passed: /[a-z]/.test(pw) },
    { key: 'number', label: 'At least one number', passed: /[0-9]/.test(pw) },
    { key: 'special', label: 'At least one special character', passed: /[^A-Za-z0-9]/.test(pw) },
  ];

  const containsUsername = username.length >= 3 && lowerPw.includes(username);
  const containsEmail =
    (email.length >= 5 && lowerPw.includes(email))
    || (emailLocal.length >= 3 && lowerPw.includes(emailLocal));
  const isCommon = COMMON_PASSWORDS.has(lowerPw);

  const passedCount = checks.filter((c) => c.passed).length;
  const isValid = checks.every((c) => c.passed) && !containsUsername && !containsEmail && !isCommon;

  let strengthLabel;
  let strengthLevel;
  if (pw.length === 0) {
    strengthLabel = '';
    strengthLevel = 0;
  } else if (isCommon || containsUsername || containsEmail || passedCount <= 2) {
    strengthLabel = 'Weak';
    strengthLevel = 1;
  } else if (passedCount === 3 || passedCount === 4) {
    strengthLabel = 'Fair';
    strengthLevel = 2;
  } else if (pw.length < 10) {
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
