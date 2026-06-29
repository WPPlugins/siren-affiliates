<?php defined('ABSPATH') || exit; ?>
<?php
$statusCode = (int) ($status ?? 500);
$action = (string) (($payload['action'] ?? 'request'));
$isSuccess = $statusCode >= 200 && $statusCode < 300;
$heading = $isSuccess ? __('Request Processed', 'siren-affiliates') : __('Request Could Not Be Processed', 'siren-affiliates');
$message = $isSuccess
    ? __('Your Siren request has been processed successfully. You can close this window or return to the site.', 'siren-affiliates')
    : __('This Siren request is no longer valid or could not be completed. Please request a new email if you still need access.', 'siren-affiliates');
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo esc_html($heading); ?></title>
</head>
<body style="margin:0;padding:0;background:#f0f0f1;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;color:#1d2327;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="padding:40px 20px;">
        <tr>
            <td align="center">
                <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="background:#fff;border:1px solid #c3c4c7;border-radius:4px;">
                    <tr>
                        <td style="padding:40px;">
                            <h1 style="margin:0 0 16px;font-size:24px;"><?php echo esc_html($heading); ?></h1>
                            <p style="margin:0 0 12px;font-size:14px;line-height:1.6;color:#50575e;">
                                <?php echo esc_html($message); ?>
                            </p>
                            <p style="margin:0 0 24px;font-size:12px;line-height:1.5;color:#8c8f94;">
                                <?php
                                printf(
                                    /* translators: %s: action name */
                                    esc_html__('Action: %s', 'siren-affiliates'),
                                    esc_html(str_replace('-', ' ', $action))
                                );
                                ?>
                            </p>
                            <a
                                href="<?php echo esc_url(home_url('/')); ?>"
                                style="display:inline-block;padding:12px 24px;background:#2271b1;color:#fff;text-decoration:none;border-radius:4px;font-size:14px;font-weight:600;"
                            >
                                <?php echo esc_html__('Return to Site', 'siren-affiliates'); ?>
                            </a>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
