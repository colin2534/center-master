<!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>支付结果确认中</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            background: #f7fafc;
            color: #0f172a;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        }
        main {
            width: min(92vw, 420px);
            padding: 32px;
            border: 1px solid #e2e8f0;
            border-radius: 24px;
            background: #ffffff;
            text-align: center;
            box-shadow: 0 24px 80px rgba(15, 23, 42, .08);
        }
        .mark {
            width: 56px;
            height: 56px;
            margin: 0 auto 18px;
            display: grid;
            place-items: center;
            border-radius: 18px;
            background: #dbeafe;
            color: #2563eb;
            font-size: 28px;
            font-weight: 900;
        }
        h1 {
            margin: 0;
            font-size: 24px;
            line-height: 1.35;
        }
        p {
            margin: 14px 0 0;
            color: #64748b;
            font-size: 14px;
            line-height: 1.8;
        }
        a {
            display: inline-block;
            margin-top: 24px;
            padding: 12px 20px;
            border-radius: 14px;
            background: #0f172a;
            color: #ffffff;
            font-size: 14px;
            font-weight: 800;
            text-decoration: none;
        }
    </style>
</head>
<body>
<main>
    <div class="mark">✓</div>
    <h1>支付结果确认中</h1>
    <p>
        页面仅用于展示支付完成后的返回结果。实际到账状态以系统查询和支付回调为准，请回到工作台查看余额。
    </p>
    <a href="/user">返回工作台</a>
</main>
</body>
</html>
