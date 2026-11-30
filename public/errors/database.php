
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Service Unavailable</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            background: #f4f7fc;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .error-container {
            background: #ffffff;
            max-width: 750px;
            width: 100%;
            padding: 55px 40px;
            border-radius: 16px;
            text-align: center;
            box-shadow: 0 10px 35px rgba(0, 0, 0, 0.07);
        }

        .error-icon {
            font-size: 65px;
            margin-bottom: 25px;
        }

        h1 {
            color: #172b4d;
            font-size: 30px;
            margin-bottom: 20px;
        }

        .error-message {
            background: #fff0f0;
            border: 1px solid #ffcaca;
            color: #c62828;
            padding: 18px;
            border-radius: 10px;
            font-size: 16px;
            line-height: 1.6;
            margin: 25px 0;
        }

        .description {
            color: #64748b;
            font-size: 16px;
            margin-bottom: 25px;
        }

        .retry-button {
            display: inline-block;
            padding: 12px 25px;
            background: #2563eb;
            color: white;
            text-decoration: none;
            border-radius: 8px;
            font-size: 15px;
            transition: background 0.2s;
        }

        .retry-button:hover {
            background: #1d4ed8;
        }

        @media (max-width: 600px) {
            .error-container {
                padding: 35px 20px;
            }

            h1 {
                font-size: 23px;
            }

            .error-message {
                font-size: 14px;
            }
        }
    </style>
</head>

<body>

    <div class="error-container">

        <div class="error-icon">⚠️</div>

        <h1>Service Temporarily Unavailable</h1>

        <div class="error-message">
            <?= htmlspecialchars($errorMessage ?? 'A database error occurred.', ENT_QUOTES, 'UTF-8') ?>
        </div>

        <p class="description">
            Please try again later.
        </p>

        <a href="javascript:location.reload()" class="retry-button">
            Try Again
        </a>

    </div>

</body>
</html>
