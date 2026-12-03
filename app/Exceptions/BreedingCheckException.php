<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * F9: a service could not be recorded with this family check (thrown by BreedingCheckService::confirmForRecording,
 * inside the recording transaction, so nothing is saved). Two reasons, both carrying the FRESH result to show again:
 *  - changed: the records changed since the person reviewed the check (or there was no valid review);
 *  - needsAcknowledgement: the check has warnings and the person did not confirm they reviewed them.
 * The recording form (F7) catches it and shows the result with the person's draft values kept.
 */
class BreedingCheckException extends RuntimeException
{
    public const CHANGED = 'changed';

    public const NEEDS_ACKNOWLEDGEMENT = 'needs_acknowledgement';

    private function __construct(public readonly string $reason, public readonly array $result, string $message)
    {
        parent::__construct($message);
    }

    public static function changed(array $result): self
    {
        return new self(self::CHANGED, $result, __('Records changed. Review this check again.'));
    }

    public static function needsAcknowledgement(array $result): self
    {
        return new self(self::NEEDS_ACKNOWLEDGEMENT, $result, __('Confirm that you have reviewed the family-record warnings for this pair.'));
    }
}
