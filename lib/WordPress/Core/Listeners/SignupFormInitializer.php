<?php

namespace Siren\WordPress\Core\Listeners;

use Siren\Vendor\PHPNomad\Auth\Exceptions\InvalidSignatureException;
use Siren\Vendor\PHPNomad\Auth\Exceptions\JwtException;
use Siren\Vendor\PHPNomad\Auth\Exceptions\TokenExpiredException;
use Siren\Vendor\PHPNomad\Auth\Services\JwtService;
use Siren\Vendor\PHPNomad\Cache\Traits\WithInstanceCache;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Http\Core\Interfaces\HttpRequestContext;

/**
 * Wires the WordPress `/wp-login.php?action=register` form to the
 * collaborator-invitation flow.
 *
 * Invitation entry point: when an admin invites a collaborator, the emailed
 * link carries a `siren_collaborator_token` JWT whose `sub` claim is the
 * collaborator ID and whose `action` claim is `register-account`. The user
 * clicks through to the WP registration page with that token in the query
 * string.
 *
 * This listener reacts to that by:
 *
 * 1. Registering a tiny JS asset on the login page that pre-fills the email
 *    field with the invited collaborator's email — we want the user to
 *    register with the same address the invitation was sent to.
 * 2. Embedding the token back into the register form as a hidden input so
 *    the POST carries it, which downstream listeners (SetupApprovedCollaboratorAccount,
 *    SetCollaboratorPrograms) read to complete the wiring after the user
 *    account is created.
 * 3. Validating on registration submit that the email typed matches the
 *    one on the token. If not, WordPress rejects the form with an error.
 *
 * Token-less requests are no-ops — the class resolves no collaborator
 * from the cache and all three hooks short-circuit. Token decoding
 * failures (expired, invalid signature) are silently treated as "no
 * token" so a stale invitation link just degrades to a normal signup.
 *
 * @see \Siren\WordPress\Core\Services\WordPressCollaboratorService::generateRegistrationUrl()
 *      — where the token is generated and attached to the invite link.
 * @see \Siren\Collaborators\Service\Listeners\SetupApprovedCollaboratorAccount
 *      — consumes the token on the flip side after WP creates the user.
 */
class SignupFormInitializer implements CanHandle
{
    use WithInstanceCache;

    protected LoggerStrategy $logger;
    protected CollaboratorDatastore $collaborators;
    protected JwtService $jwt;
    protected HttpRequestContext $request;

    public function __construct(
        JwtService $service,
        LoggerStrategy $logger,
        CollaboratorDatastore $collaborators,
        HttpRequestContext $request
    )
    {
        $this->jwt = $service;
        $this->collaborators = $collaborators;
        $this->logger = $logger;
        $this->request = $request;
    }

    protected function getTokenString(): ?string
    {
        return $this->request->getParam('siren_collaborator_token');
    }

    protected function getToken(): array
    {
        return $this->getFromInstanceCache('token', function () {
            $token = $this->getTokenString();

            if (!$token) {
                return [];
            }

            try {
                return $this->jwt->decodeJwt($token);
            } catch (InvalidSignatureException|TokenExpiredException $e) {
                return [];
            } catch (JwtException $e) {
                $this->logger->logException($e);
                return [];
            }
        });
    }

    protected function getCollaborator(): ?Collaborator
    {
        return $this->getFromInstanceCache('collaborator', function () {
            $token = $this->getToken();

            if (Arr::get($token, 'action') !== 'register-account' || !Arr::get($token, 'sub')) {
                return null;
            }

            try {
                $collaborator = $this->collaborators->find((int) Arr::get($token, 'sub'));

                if ($collaborator instanceof Collaborator) {
                    return $collaborator;
                }

                return null;
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
                return null;
            }
        });
    }

    protected function enqueueEmailPrefillScript(Collaborator $collaborator): void
    {
        $scriptPath = __DIR__ . '/assets/registration-email-prefill.js';
        $version = file_exists($scriptPath) ? (string) filemtime($scriptPath) : '';

        wp_register_script(
            'siren-registration-email-prefill',
            plugins_url('assets/registration-email-prefill.js', __FILE__),
            [],
            $version,
            ['in_footer' => true, 'strategy' => 'defer']
        );
        wp_localize_script(
            'siren-registration-email-prefill',
            'sirenRegistrationEmailPrefill',
            ['email' => (string) $collaborator->getEmail()]
        );
        wp_enqueue_script('siren-registration-email-prefill');
    }

    protected function validateRegistrationEmail(\WP_Error $errors): \WP_Error
    {
        $collaborator = $this->getCollaborator();

        if (!$collaborator instanceof Collaborator) {
            return $errors;
        }

        $email = $this->request->getBodyParam('user_email') ?? '';
        if (strcasecmp($email, (string) $collaborator->getEmail()) !== 0) {
            $errors->add(
                'siren_collaborator_email_mismatch',
                __('Please register with the email address from your collaborator invitation.', 'siren-affiliates')
            );
        }

        return $errors;
    }

    protected function maybeEnqueueEmailPrefillScript(): void
    {
        $collaborator = $this->getCollaborator();

        if ($collaborator instanceof Collaborator) {
            $this->enqueueEmailPrefillScript($collaborator);
        }
    }

    private function embedToken(): void
    {
        $tokenString = $this->getTokenString();
        $token = $this->getToken();

        if ($token && $tokenString) {
            echo '<input type="hidden" name="siren_collaborator_token" id="siren_collaborator_token" value="' . esc_attr($tokenString) . '"/>';
        }
    }

    public function handle(Event $event): void
    {
        add_filter('registration_errors', fn($errors, $sanitizedUserLogin, $userEmail) => $this->validateRegistrationEmail($errors), 10, 3);
        add_action('login_enqueue_scripts', fn() => $this->maybeEnqueueEmailPrefillScript());
        add_action('register_form', fn() => $this->embedToken());
    }
}
