<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login Verification</title>
</head>
<body style="margin:0; padding:24px; background-color:#F4F4F5; font-family:Arial, Helvetica, sans-serif; color:#18181B;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:520px; margin:0 auto; background-color:#ffffff; border:1px solid #D4D4D8;">
        <tr>
            <td style="background-color:#18181B; padding:22px 24px; text-align:center; color:#ffffff;">
                <div style="font-size:17px; font-weight:700; letter-spacing:3px; text-transform:uppercase;">{{ $businessName }}</div>
                <div style="font-size:11px; color:#A1A1AA; margin-top:4px; text-transform:uppercase; letter-spacing:1.5px;">Admin Security Verification</div>
            </td>
        </tr>
        <tr>
            <td style="padding:28px 24px;">
                <p style="margin:0 0 12px; font-size:14px;">Hello {{ $adminName }},</p>
                <p style="margin:0 0 20px; font-size:13px; line-height:1.6; color:#52525B;">
                    A sign-in attempt was initiated for your {{ $businessName }} Admin account. Enter this one-time verification code to complete sign-in:
                </p>

                <div style="background-color:#FAFAFA; border:1px solid #D4D4D8; padding:18px; text-align:center; margin:0 0 20px;">
                    <div style="font-size:10px; text-transform:uppercase; letter-spacing:1.5px; color:#52525B; font-weight:700; margin-bottom:6px;">Admin Login OTP</div>
                    <div style="font-size:30px; font-weight:800; letter-spacing:6px; color:#18181B; font-family:monospace;">{{ $otp }}</div>
                </div>

                <p style="margin:0 0 8px; font-size:12px; color:#52525B;">
                    This code expires in <strong>{{ $expiresInMinutes }} minutes</strong>. Never share this code with anyone.
                </p>
                <p style="margin:0; font-size:12px; color:#71717A;">
                    If you did not attempt to sign in, change your administrator password immediately.
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
