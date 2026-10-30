<?php defined('ABSPATH') || exit; ?>
<?php
/**
 * Tells an applicant their application was declined. Short, with no reason,
 * since none is stored. Lists what they applied to.
 *
 * @see \Siren\Collaborators\Service\Emails\CollaboratorDeclinedEmail
 */
$lists = [
    __('Programs:', 'siren-affiliates') => isset($programs) && is_array($programs) ? $programs : [],
    __('Distributors:', 'siren-affiliates') => isset($distributors) && is_array($distributors) ? $distributors : [],
    __('Collaborator Groups:', 'siren-affiliates') => isset($groups) && is_array($groups) ? $groups : [],
];
$applied = array_filter($lists);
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
                            <h1 style="margin:0 0 24px;font-size:24px;color:#1d2327;"><?php echo esc_html__('An Update On Your Application', 'siren-affiliates'); ?></h1>
                            <p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#50575e;"><?php echo esc_html__('Thank you for applying. We are not able to approve your application at this time.', 'siren-affiliates'); ?></p>
                            <?php if ($applied !== []) : ?>
                                <p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#50575e;"><?php echo esc_html__('You applied to:', 'siren-affiliates'); ?></p>
                                <?php foreach ($applied as $heading => $names) : ?>
                                    <p style="margin:0 0 8px;font-size:14px;line-height:1.6;color:#50575e;"><?php echo esc_html($heading); ?></p>
                                    <ul style="margin:0 0 24px 20px;padding:0;color:#50575e;font-size:14px;line-height:1.6;">
                                        <?php foreach ($names as $name) : ?>
                                            <li><?php echo esc_html((string) $name); ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            <p style="margin:0;font-size:14px;line-height:1.6;color:#50575e;"><?php echo esc_html__('We appreciate your interest.', 'siren-affiliates'); ?></p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
