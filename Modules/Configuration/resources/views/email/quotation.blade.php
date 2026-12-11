<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>{{ $subject ?? __('Quotation') }}</title>
    <!--[if mso]>
    <noscript>
        <xml>
            <o:OfficeDocumentSettings>
                <o:PixelsPerInch>96</o:PixelsPerInch>
            </o:OfficeDocumentSettings>
        </xml>
    </noscript>
    <![endif]-->
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            line-height: 1.6;
            color: #1f2937;
            background-color: #f3f4f6;
            margin: 0;
            padding: 0;
            -webkit-font-smoothing: antialiased;
        }
        .email-wrapper {
            width: 100%;
            background-color: #f3f4f6;
            padding: 40px 20px;
        }
        .email-container {
            max-width: 600px;
            margin: 0 auto;
            background-color: #ffffff;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -2px rgba(0, 0, 0, 0.1);
        }
        .email-header {
            background: linear-gradient(135deg, #087f82 0%, #0d9488 100%);
            color: #ffffff;
            padding: 32px 40px;
            text-align: center;
        }
        .email-header h1 {
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 6px;
            letter-spacing: -0.025em;
        }
        .email-header .company-name {
            font-size: 16px;
            opacity: 0.95;
            font-weight: 500;
        }
        .quotation-badge {
            display: inline-block;
            background: rgba(255, 255, 255, 0.2);
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
            margin-top: 16px;
            letter-spacing: 0.02em;
        }
        .email-body {
            padding: 40px 40px 32px;
        }
        .greeting {
            font-size: 18px;
            font-weight: 600;
            color: #111827;
            margin-bottom: 20px;
        }
        .message-content {
            font-size: 15px;
            color: #4b5563;
            margin-bottom: 24px;
        }
        .message-content p {
            margin-bottom: 12px;
        }
        .attachment-notice {
            background: linear-gradient(135deg, #f0fdfa 0%, #ccfbf1 100%);
            border-left: 4px solid #087f82;
            padding: 16px 20px;
            border-radius: 0 8px 8px 0;
            margin: 24px 0;
            font-size: 14px;
            color: #3730a3;
            font-weight: 500;
        }
        .attachment-notice strong {
            display: block;
            margin-bottom: 4px;
            color: #087f82;
        }
        .email-footer {
            background-color: #f9fafb;
            padding: 24px 40px;
            border-top: 1px solid #e5e7eb;
            text-align: center;
        }
        .email-footer p {
            font-size: 13px;
            color: #6b7280;
            margin: 0;
        }
        .email-footer .thanks {
            font-weight: 600;
            color: #374151;
            margin-bottom: 8px;
        }
        .divider {
            height: 1px;
            background: #e5e7eb;
            margin: 24px 0;
        }
    </style>
</head>
<body>
    <div class="email-wrapper">
        <div class="email-container">
            <div class="email-header">
                <h1>{{ __('Quotation') }}</h1>
                <div class="company-name">{{ $companyName ?? config('app.name') }}</div>
                @if(!empty($referenceNo))
                    <span class="quotation-badge">{{ __('Reference') }}: {{ $referenceNo }}</span>
                @endif
            </div>

            <div class="email-body">
                <div class="message-content">
                    {!! nl2br(e($message_test ?? __('Please find your quotation attached to this email.'))) !!}
                </div>

                <div class="attachment-notice">
                    <strong>{{ __('Attachment') }}</strong>
                    {{ __('Your quotation is attached to this email as a PDF. Please open the attachment to view the full details.') }}
                </div>
            </div>

            <div class="email-footer">
                <p class="thanks">{{ __('Thank you for your business.') }}</p>
                <p>{{ $companyName ?? '' }}</p>
            </div>
        </div>
    </div>
</body>
</html>
