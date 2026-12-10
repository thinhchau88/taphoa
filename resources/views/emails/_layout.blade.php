<!DOCTYPE html>
<html lang="vi">
<head><meta charset="utf-8"><title>{{ $subject }}</title></head>
<body style="margin:0;padding:0;background:#f4f6f8;font-family:Arial,Helvetica,sans-serif;color:#222;">
<table width="100%" cellpadding="0" cellspacing="0" style="padding:24px 0;"><tr><td align="center">
    <table width="600" cellpadding="0" cellspacing="0" style="background:#fff;border-radius:6px;padding:24px;max-width:600px;">
        <tr><td>
            <h2 style="margin:0 0 16px;font-size:18px;">{{ $data['store_name'] ?? config('app.name') }}</h2>
            @yield('content')
            <p style="margin:24px 0 0;font-size:12px;color:#888;">Email tự động, vui lòng không trả lời.</p>
        </td></tr>
    </table>
</td></tr></table>
</body>
</html>
