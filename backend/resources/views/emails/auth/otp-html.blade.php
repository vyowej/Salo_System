<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>{{ $emailTitle ?? 'SALO Verification Code' }}</title>
</head>
<body style="margin:0;padding:0;background-color:#FAF5EF;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#231812;-webkit-font-smoothing:antialiased;">
  <!-- Preheader (hidden preview text in inbox list) -->
  <div style="display:none;max-height:0;overflow:hidden;opacity:0;mso-hide:all;">
    Your SALO verification code is {{ $otpCode }}. It expires in {{ $expiryMinutes }} minutes.
  </div>

  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#FAF5EF;padding:32px 16px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:520px;background-color:#FFFFFF;border-radius:16px;overflow:hidden;border:1px solid #EFE5D8;box-shadow:0 8px 24px rgba(35,24,18,0.06);">
          <!-- Top Terracotta Accent Bar -->
          <tr>
            <td style="height:6px;background-color:#D65A2E;font-size:0;line-height:0;">&nbsp;</td>
          </tr>

          <!-- Brand Header -->
          <tr>
            <td align="center" style="padding:28px 32px 20px;border-bottom:1px solid #F3EAE0;">
              <div style="font-size:26px;font-weight:900;letter-spacing:4px;color:#D65A2E;line-height:1;">
                SALO
              </div>
              <div style="margin-top:6px;font-size:11px;font-weight:700;letter-spacing:2.2px;color:#8C7365;text-transform:uppercase;">
                Order &middot; Reserve &middot; Gather
              </div>
            </td>
          </tr>

          <!-- Main Body -->
          <tr>
            <td style="padding:32px 32px 28px;">
              <h1 style="margin:0 0 12px;font-size:21px;font-weight:800;color:#231812;line-height:1.3;">
                {{ $emailTitle ?? 'Verify Your Email' }}
              </h1>

              <p style="margin:0 0 10px;font-size:15px;line-height:1.6;color:#4A3B32;">
                Hello{{ !empty($recipientName) ? ' ' . $recipientName : '' }},
              </p>

              <p style="margin:0 0 24px;font-size:15px;line-height:1.6;color:#4A3B32;">
                {{ $introText ?? 'Use the 6-digit verification code below to continue on SALO:' }}
              </p>

              <!-- Highlighted 6-Digit OTP Card -->
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 24px;">
                <tr>
                  <td align="center" style="background-color:#FFF7ED;border:2px solid #FDBA74;border-radius:14px;padding:24px 20px;">
                    <div style="font-size:11px;font-weight:800;letter-spacing:1.8px;color:#9A3412;text-transform:uppercase;margin-bottom:10px;">
                      Your Verification Code
                    </div>
                    <div style="font-family:'SFMono-Regular',Consolas,'Liberation Mono',Menlo,Courier,monospace;font-size:38px;font-weight:900;letter-spacing:10px;color:#D65A2E;line-height:1.2;padding-left:10px;user-select:all;">
                      {{ $otpCode }}
                    </div>
                    <div style="margin-top:12px;display:inline-block;background-color:#FFEDD5;color:#9A3412;font-size:12px;font-weight:700;padding:4px 12px;border-radius:999px;">
                      Expires in {{ $expiryMinutes }} minutes
                    </div>
                  </td>
                </tr>
              </table>

              <!-- Security Reminder Box -->
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 20px;">
                <tr>
                  <td style="background-color:#FAF7F2;border-left:4px solid #D65A2E;border-radius:8px;padding:12px 14px;font-size:13px;line-height:1.5;color:#5C4B41;">
                    <strong style="color:#231812;">Security reminder:</strong> Never share this code with anyone. SALO staff will never ask for your verification code.
                  </td>
                </tr>
              </table>

              <p style="margin:0;font-size:13px;line-height:1.6;color:#8C7365;">
                If you did not request this code, you can safely ignore this email. Your account remains secure.
              </p>
            </td>
          </tr>

          <!-- Footer -->
          <tr>
            <td align="center" style="padding:18px 32px 24px;background-color:#FCF9F5;border-top:1px solid #F3EAE0;">
              <div style="font-size:12px;font-weight:700;color:#6E5A4F;">
                SALO &mdash; Where Good Food Brings Us Together
              </div>
              <div style="margin-top:4px;font-size:11px;color:#A18C7E;">
                This is an automated message. Please do not reply to this email.
              </div>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
