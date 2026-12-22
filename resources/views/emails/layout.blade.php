<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $subjectLine ?? $brandName }}</title>
</head>
<body style="margin:0;padding:24px;background-color:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;color:#18181b;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:8px;overflow:hidden;border:1px solid #e4e4e7;">
        <tr>
            <td style="padding:20px 24px;background-color:{{ $primaryColor }};color:#ffffff;font-weight:600;font-size:18px;">
                {{ $brandName }}
            </td>
        </tr>
        <tr>
            <td style="padding:24px;">
                @yield('content')
            </td>
        </tr>
        <tr>
            <td style="padding:16px 24px;background-color:#fafafa;border-top:1px solid #e4e4e7;font-size:12px;color:#71717a;">
                Sent by {{ $brandName }}
            </td>
        </tr>
    </table>
</body>
</html>
