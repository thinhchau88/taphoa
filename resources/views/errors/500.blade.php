{{-- Self-contained on purpose: it must render even when the database or the asset build is unavailable. --}}
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Đã có lỗi xảy ra</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; color: #212529; display: grid; place-items: center; min-height: 100vh; text-align: center; padding: 24px; }
        h1 { font-size: 1.75rem; margin: 0 0 .5rem; }
        p { color: #6b7280; margin: 0 0 1.5rem; }
        a { display: inline-block; background: #064c50; color: #fff; padding: 14px 28px; border-radius: 10px; text-decoration: none; font-weight: 600; }
    </style>
</head>
<body>
    <main>
        <h1>Đã có lỗi xảy ra</h1>
        <p>Chúng tôi đã ghi nhận sự cố và sẽ khắc phục sớm. Vui lòng thử lại sau.</p>
        <a href="{{ url('/') }}">Về trang chủ</a>
    </main>
</body>
</html>
