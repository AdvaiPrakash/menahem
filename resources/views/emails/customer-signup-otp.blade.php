<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email Verification Code</title>
</head>
<body style="margin:0; padding:24px; background-color:#F6F4EB; font-family:Arial, Helvetica, sans-serif; color:#2B3326;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:520px; margin:0 auto; background-color:#ffffff; border:1px solid #E5E7EB; border-radius:12px; overflow:hidden;">
        <tr>
            <td style="background-color:#384230; padding:24px; text-align:center; color:#ffffff;">
                <div style="font-size:18px; font-weight:700; letter-spacing:3px; text-transform:uppercase;">{{ $businessName }}</div>
                <div style="font-size:12px; color:#B5C1A5; margin-top:4px;">Account Verification</div>
            </td>
        </tr>
        <tr>
            <td style="padding:28px 24px;">
                <p style="margin:0 0 12px; font-size:14px;">Hello {{ $customerName }},</p>
                <p style="margin:0 0 20px; font-size:13px; line-height:1.6; color:#5C6654;">
                    Use the one-time verification code below to complete your {{ $businessName }} account registration.
                </p>

                <div style="background-color:#FAF8F5; border:1px solid #D7C7B2; border-radius:10px; padding:18px; text-align:center; margin:0 0 20px;">
                    <div style="font-size:11px; text-transform:uppercase; letter-spacing:1.5px; color:#5C6654; font-weight:700; margin-bottom:6px;">Your Verification OTP</div>
                    <div style="font-size:30px; font-weight:800; letter-spacing:6px; color:#2B3326; font-family:monospace;">{{ $otp }}</div>
                </div>

                <p style="margin:0 0 8px; font-size:12px; color:#5C6654;">
                    This code expires in <strong>{{ $expiresInMinutes }} minutes</strong>. For your security, do not share it with anyone.
                </p>
                <p style="margin:0; font-size:12px; color:#5C6654;">
                    If you did not request this signup, you can safely ignore this email.
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
