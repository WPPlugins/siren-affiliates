<?php defined('ABSPATH') || exit; ?>
<?php
/**
 * Tells an applicant they were approved. Lists the programs, distributors
 * and collaborator groups they are in, and links account setup when the
 * site offers it, or the sign-in page.
 *
 * @see \Siren\Collaborators\Service\Emails\CollaboratorApprovedEmail
 */
$lists = [
    __('Programs:', 'siren-affiliates') => isset($programs) && is_array($programs) ? $programs : [],
    __('Distributors:', 'siren-affiliates') => isset($distributors) && is_array($distributors) ? $distributors : [],
    __('Collaborator Groups:', 'siren-affiliates') => isset($groups) && is_array($groups) ? $groups : [],
];
$setupUrl = isset($setupUrl) && is_string($setupUrl) && $setupUrl !== '' ? $setupUrl : null;
$signInUrl = isset($signInUrl) && is_string($signInUrl) && $signInUrl !== '' ? $signInUrl : null;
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
                            <h1 style="margin:0 0 24px;font-size:24px;color:#1d2327;"><?php echo esc_html__('Your Application Was Approved', 'siren-affiliates'); ?></h1>
                            <p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#50575e;"><?php echo esc_html__('Thank you for applying. You are now a collaborator.', 'siren-affiliates'); ?></p>
                            <?php foreach ($lists as $heading => $names) : ?>
                                <?php if (!empty($names)) : ?>
                                    <p style="margin:0 0 8px;font-size:14px;line-height:1.6;color:#50575e;"><?php echo esc_html($heading); ?></p>
                                    <ul style="margin:0 0 24px 20px;padding:0;color:#50575e;font-size:14px;line-height:1.6;">
                                        <?php foreach ($names as $name) : ?>
                                            <li><?php echo esc_html((string) $name); ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            <?php endforeach; ?>
                            <?php if ($setupUrl !== null || $signInUrl !== null) : ?>
                                <p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#50575e;">
                                    <?php echo $setupUrl !== null
                                        ? esc_html__('Set up your account to see your links and rewards.', 'siren-affiliates')
                                        : esc_html__('Sign in to see your links and rewards.', 'siren-affiliates'); ?>
                                </p>
                                <table role="presentation" cellpadding="0" cellspacing="0" style="margin:24px 0;">
                                    <tr>
                                        <td style="background:#2271b1;border-radius:4px;">
                                            <a href="<?php echo esc_url((string) ($setupUrl ?? $signInUrl)); ?>" style="display:inline-block;padding:12px 24px;color:#fff;text-decoration:none;font-size:14px;font-weight:600;">
                                                <?php echo $setupUrl !== null ? esc_html__('Set Up My Account', 'siren-affiliates') : esc_html__('Sign In', 'siren-affiliates'); ?>
                                            </a>
                                        </td>
                                    </tr>
                                </table>
                            <?php endif; ?>
                            <p style="margin:0;font-size:12px;line-height:1.5;color:#8c8f94;"><?php echo esc_html__('If you did not apply, you can ignore this email.', 'siren-affiliates'); ?></p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
