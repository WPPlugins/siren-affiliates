<?php

namespace Siren\Collaborators\Core\Models;

/**
 * One invitation a merchant sends: an email address, and what the person
 * joins when they accept.
 *
 * The merchant gives only the address. The person fills in their own name
 * when they accept, and accepting creates their collaborator record, or
 * completes the one the merchant already made, such as someone placed in a
 * chain. It then adds them to the programs, distributors and groups named
 * here and sets the status the merchant chose.
 *
 * The invitation travels as a signed token, the way a registration form's
 * settings do ({@see \Siren\Collaborators\Rest\Service\CreateSignupFormJwt}),
 * so nothing is stored until the person accepts.
 */
final class CollaboratorInvitation
{
    /** The person joins as active when they accept. */
    public const ACTIVATE = 'active';

    /** The person joins as pending, for the merchant to review. */
    public const PENDING = 'pending';

    /** The longest message a merchant may write, in characters. */
    public const MAX_MESSAGE_LENGTH = 1000;

    /**
     * @param string $email The invited address.
     * @param list<int> $programIds The programs the person joins.
     * @param list<int> $distributorIds The distributors the person joins.
     * @param list<int> $groupIds The collaborator groups the person joins.
     * @param string $statusOnAccept {@see self::ACTIVATE} or {@see self::PENDING}.
     * @param string|null $message The merchant's own words for the email, as plain text. Null keeps Siren's.
     */
    public function __construct(
        public readonly string $email,
        public readonly array $programIds = [],
        public readonly array $distributorIds = [],
        public readonly array $groupIds = [],
        public readonly string $statusOnAccept = self::ACTIVATE,
        public readonly ?string $message = null
    ) {
        if (!in_array($statusOnAccept, self::statuses(), true)) {
            throw new \InvalidArgumentException(\esc_html(sprintf('"%s" is not a status an invitation can set.', $statusOnAccept)));
        }
    }

    /**
     * @return list<string>
     */
    public static function statuses(): array
    {
        return [self::ACTIVATE, self::PENDING];
    }

    /**
     * @return array{email: string, programIds: list<int>, distributorIds: list<int>, groupIds: list<int>, statusOnAccept: string, message: string|null}
     */
    public function toArray(): array
    {
        return [
            'email' => $this->email,
            'programIds' => $this->programIds,
            'distributorIds' => $this->distributorIds,
            'groupIds' => $this->groupIds,
            'statusOnAccept' => $this->statusOnAccept,
            'message' => $this->message,
        ];
    }

    /**
     * @param array<string, mixed> $data What {@see toArray()} returned, or a token's claims.
     * @throws \InvalidArgumentException When the data names no address or an unknown status.
     */
    public static function fromArray(array $data): self
    {
        $email = trim((string) ($data['email'] ?? ''));

        if ($email === '') {
            throw new \InvalidArgumentException('An invitation needs an email address.');
        }

        return new self(
            $email,
            self::ids($data['programIds'] ?? []),
            self::ids($data['distributorIds'] ?? []),
            self::ids($data['groupIds'] ?? []),
            (string) ($data['statusOnAccept'] ?? self::ACTIVATE),
            self::cleanMessage($data['message'] ?? null)
        );
    }

    /**
     * A message as the email reads it: plain text with one kind of line
     * break and no control characters. Nothing written means null, so the
     * email keeps Siren's words.
     */
    public static function cleanMessage(mixed $message): ?string
    {
        if (!is_string($message)) {
            return null;
        }

        $text = str_replace(["\r\n", "\r"], "\n", $message);
        $text = trim((string) preg_replace('/[^\P{Cc}\n]/u', '', $text));

        return $text === '' ? null : $text;
    }

    /**
     * @return list<int>
     */
    protected static function ids(mixed $ids): array
    {
        if (!is_array($ids)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
    }
}
