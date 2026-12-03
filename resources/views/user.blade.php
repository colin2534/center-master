<!DOCTYPE html>
<html lang="cn">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/favicon.ico">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ config('app.internal_brand') ? '诺盾AI工作台' : '鲸贝新媒体运营工作台' }}</title>
</head>

<body class="font-sans antialiased">
<div id="app"></div>
<script>
    window.__SERVER_TRANSPORT_CRYPTO_PUBLIC_KEY__ = @json(config('app.transport_crypto_public_key'));
    window.__SMS_LOGIN_ENABLED__ = @json(config('app.sms_login_enabled'));
    window.__INTERNAL_BRAND__ = @json(config('app.internal_brand'));
</script>
@vite(['resources/js/user/main.ts'])
</body>
</html>
