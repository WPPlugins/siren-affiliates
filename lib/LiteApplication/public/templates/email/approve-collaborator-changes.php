<?php defined('ABSPATH') || exit; ?>
<?php
use Siren\Collaborators\Core\Models\Collaborator;

$actionUrl = add_query_arg('siren-token', (string) ($token ?? ''), home_url('/'));
$collaboratorEmail = isset($collaborator) && $collaborator instanceof Collaborator
    ? (string) $collaborator->getEmail()
    : '';
?>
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
                            <h1 style="margin:0 0 24px;font-size:24px;color:#1d2327;"><?php echo esc_html__('Approve Collaborator Program Changes', 'siren-affiliates'); ?></h1>
                            <p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#50575e;">
                                <?php
                                printf(
                                    /* translators: %s: collaborator email */
                                    esc_html__('%s requested access to additional programs.', 'siren-affiliates'),
                                    esc_html($collaboratorEmail)
                                );
                                ?>
                            </p>
                            <?php if (!empty($newPrograms)) : ?>
                                <p style="margin:0 0 8px;font-size:14px;line-height:1.6;color:#50575e;"><?php echo esc_html__('Requested Programs:', 'siren-affiliates'); ?></p>
                                <ul style="margin:0 0 24px 20px;padding:0;color:#50575e;font-size:14px;line-height:1.6;">
                                    <?php foreach ($newPrograms as $program) : ?>
                                        <li><?php echo esc_html((string) $program->getName()); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                            <?php if (!empty($distributors) && is_array($distributors)) : ?>
                                <p style="margin:0 0 8px;font-size:14px;line-height:1.6;color:#50575e;"><?php echo esc_html__('Requested Distributors:', 'siren-affiliates'); ?></p>
                                <ul style="margin:0 0 24px 20px;padding:0;color:#50575e;font-size:14px;line-height:1.6;">
                                    <?php foreach ($distributors as $distributorName) : ?>
                                        <li><?php echo esc_html((string) $distributorName); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                            <?php if (!empty($groups) && is_array($groups)) : ?>
                                <p style="margin:0 0 8px;font-size:14px;line-height:1.6;color:#50575e;"><?php echo esc_html__('Requested Collaborator Groups:', 'siren-affiliates'); ?></p>
                                <ul style="margin:0 0 24px 20px;padding:0;color:#50575e;font-size:14px;line-height:1.6;">
                                    <?php foreach ($groups as $groupName) : ?>
                                        <li><?php echo esc_html((string) $groupName); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                            <table role="presentation" cellpadding="0" cellspacing="0" style="margin:24px 0;">
                                <tr>
                                    <td style="background:#2271b1;border-radius:4px;">
                                        <a href="<?php echo esc_url($actionUrl); ?>" style="display:inline-block;padding:12px 24px;color:#fff;text-decoration:none;font-size:14px;font-weight:600;">
                                            <?php echo esc_html__('Approve Changes', 'siren-affiliates'); ?>
                                        </a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
