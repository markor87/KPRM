<!DOCTYPE html>
<html lang="sr" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!--[if mso]>
    <noscript><xml><o:OfficeDocumentSettings><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml></noscript>
    <![endif]-->
    <title>{{ $naslov }}</title>
    <style>
        body, table, td { -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
        table, td { mso-table-lspace: 0pt; mso-table-rspace: 0pt; border-collapse: collapse; }
        body { margin: 0; padding: 0; background-color: #f0f2f5; }
    </style>
</head>
<body style="margin:0; padding:0; background-color:#f0f2f5; font-family:'Segoe UI',Tahoma,Geneva,Verdana,sans-serif;">

<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" bgcolor="#f0f2f5">
<tr><td align="center" style="padding:40px 20px;">

    <!-- Container 560px -->
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="560" style="max-width:560px; width:100%;">

        <!-- HEADER -->
        <tr>
            <td bgcolor="#1e3a5f" align="center" style="padding:28px 40px; background-color:#1e3a5f;">
                <p style="margin:0 0 8px 0; font-size:11px; font-weight:600; letter-spacing:3px; text-transform:uppercase; color:#93c5fd; font-family:'Segoe UI',Tahoma,Geneva,Verdana,sans-serif;">КПРМ</p>
                <h1 style="margin:0; font-size:22px; font-weight:600; color:#ffffff; font-family:'Segoe UI',Tahoma,Geneva,Verdana,sans-serif; mso-line-height-rule:exactly; line-height:30px;">{{ $naslov }}</h1>
            </td>
        </tr>

        <!-- BODY: текст из шаблона, преломи редова као што их је колега откуцао -->
        <tr>
            <td bgcolor="#ffffff" style="padding:36px 40px 32px 40px; background-color:#ffffff; font-size:14px; color:#374151; line-height:22px; mso-line-height-rule:exactly; font-family:'Segoe UI',Tahoma,Geneva,Verdana,sans-serif;">
                {!! nl2br(e($tekst)) !!}
            </td>
        </tr>

        <!-- FOOTER -->
        <tr>
            <td bgcolor="#f8fafc" align="center" style="background-color:#f8fafc; border-top:1px solid #e5e7eb; padding:18px 40px; font-size:12px; color:#9ca3af; line-height:20px; mso-line-height-rule:exactly; font-family:'Segoe UI',Tahoma,Geneva,Verdana,sans-serif;">
                @if ($odgovorNa)
                    <p style="margin:0;">Одговор на ову поруку стиже на {{ $odgovorNa }}.</p>
                @else
                    <p style="margin:0;">Ово је аутоматска порука — молимо не одговарајте.</p>
                @endif
                <p style="margin:4px 0 0 0;">&copy; {{ date('Y') }} КПРМ &mdash; Сва права задржана</p>
            </td>
        </tr>

    </table>

</td></tr>
</table>

</body>
</html>
