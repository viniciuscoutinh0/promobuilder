{{-- Frame of every app email (ADR 0012): the template only writes the content. Inline styles, since mail clients drop stylesheets. --}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $appName }}</title>
</head>
<body style="margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#18181b;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f5;">
        <tr>
            <td align="center" style="padding:24px 12px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border:1px solid #e4e4e7;border-radius:12px;">
                    <tr>
                        <td style="padding:20px 24px;border-bottom:1px solid #e4e4e7;font-size:16px;font-weight:600;">{{ $appName }}</td>
                    </tr>
                    @if ($notice ?? null)
                        <tr>
                            <td style="padding:12px 24px;background:#fef9c3;border-bottom:1px solid #fde68a;font-size:13px;color:#713f12;">{{ $notice }}</td>
                        </tr>
                    @endif
                    <tr>
                        <td style="padding:24px;font-size:15px;line-height:1.6;">{!! $content !!}</td>
                    </tr>
                </table>
                <p style="margin:16px 0 0;font-size:12px;color:#71717a;">Enviado pelo app {{ $appName }} via PromoBuilder.</p>
            </td>
        </tr>
    </table>
</body>
</html>
