<?php defined('ABSPATH') || exit; ?>
<?php $actionUrl = add_query_arg('siren-token', (string) ($jwt ?? ''), home_url('/')); ?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
</head>
<body style="margin:0;padding:0;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;background:#f0f0f1;color:#1d2327;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="padding:40px 20px;background:#f0f0f1;">
        <tr>
            <td align="center">
                <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="background:#fff;border:1px solid #c3c4c7;border-radius:4px;">
                    <tr>
                        <td style="padding:40px;">
                            <h1 style="margin:0 0 24px;font-size:24px;color:#1d2327;"><?php echo esc_html__('Confirm Your Account Update', 'siren-affiliates'); ?></h1>
                            <p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#50575e;">
                                <?php echo esc_html__('Someone used your email address to request changes to your collaborator account, such as the programs you belong to. Confirm the request if this was you.', 'siren-affiliates'); ?>
                            </p>
                            <table role="presentation" cellpadding="0" cellspacing="0" style="margin:24px 0;">
                                <tr>
                                    <td style="background:#2271b1;border-radius:4px;">
                                        <a href="<?php echo esc_url($actionUrl); ?>" style="display:inline-block;padding:12px 24px;color:#fff;text-decoration:none;font-size:14px;font-weight:600;">
                                            <?php echo esc_html__('Confirm Changes', 'siren-affiliates'); ?>
                                        </a>
                                    </td>
                                </tr>
                            </table>
                            <p style="margin:0;font-size:12px;line-height:1.5;color:#8c8f94;">
                                <?php echo esc_html__('If you did not request this, you can safely ignore this email.', 'siren-affiliates'); ?>
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
