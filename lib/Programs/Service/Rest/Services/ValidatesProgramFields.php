<?php

namespace Siren\Programs\Service\Rest\Services;

use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Programs\Core\Models\Program;
use Siren\Validations\Core\CalculationChecks;
use Siren\Validations\Core\IsBoolean;
use Siren\Validations\Core\IsNumberInRange;
use Siren\Validations\Core\IsListOf;
use Siren\Validations\Core\IsMap;
use Siren\Validations\Core\IsText;
use Siren\Validations\Core\IsWholeNumber;
use Siren\Validations\Core\Limits;

/**
 * The type and length checks the program create and update routes share.
 *
 * Every field a listener of the program action event reads is checked here,
 * before anything is written. A wrong JSON type used to reach a typed PHP
 * call and fail with a 500, sometimes after the listener had already deleted
 * the rows it was about to replace.
 */
trait ValidatesProgramFields
{
    /**
     * @param callable(): string[] $engagementTypeKeys The registered engagement types, read
     *        only when a request is validated.
     * @param callable(int): \Siren\Vendor\PHPNomad\Rest\Interfaces\Validation $payoutLimit Builds the
     *        check on a fixed payout for a given minimum. The controller supplies
     *        it, because only it knows which currency the program pays in.
     * @return array<string, ValidationSet>
     */
    protected function programFieldValidations(bool $creating, callable $engagementTypeKeys, callable $payoutLimit): array
    {
        $name = (new ValidationSet())->addValidation(fn() => new IsText(Program::NAME_LENGTH, 1));
        // An update may send null for "no description". A create must send text, which may be empty.
        $description = (new ValidationSet())->addValidation(
            fn() => $creating ? new IsText(Program::DESCRIPTION_LENGTH) : (new IsText(Program::DESCRIPTION_LENGTH))->nullable()
        );
        $engagementTypes = (new ValidationSet())->addValidation(
            fn() => new IsMap($engagementTypeKeys(), [CalculationChecks::class, 'calculation'])
        );

        if ($creating) {
            $name->setRequired();
            $description->setRequired();
            $engagementTypes->setRequired();
        }

        return [
            'name' => $name,
            'description' => $description,
            'engagementTypes' => $engagementTypes,
            // Held triggers that aren't available here are kept on save
            // unless they are named here, so a person can drop one on purpose.
            'removedEngagementTypes' => (new ValidationSet())
                ->addValidation(fn() => IsListOf::ofText(255, 100)->nullable()),
            'incentiveTypeArgs' => (new ValidationSet())->addValidation(fn() => (new IsMap())->nullable()),

            // The numbers a program pays by. Which of them is required depends
            // on the incentive type, and the incentive validation listeners
            // say so. The ranges are checked here whenever a value is sent, on
            // create and on update. They used to be checked on create only,
            // and only for "greater than zero", so a rate of 1000000 percent
            // was saved.
            //
            // A commission above 100 percent of a sale pays out more than the
            // sale brought in, on every sale, so it is refused. A program that
            // should pay more than the order is worth is a fixed payout.
            'incentiveTypeArgs.transactionPercent' => (new ValidationSet())->addValidation(
                fn() => (new IsNumberInRange($creating ? ProgramLimits::MIN_PERCENT : 0, ProgramLimits::MAX_PERCENT, 2))->nullable()
            ),
            // Payouts are stored amounts in the program's currency: cents for
            // dollars, whole units for a points currency.
            'incentiveTypeArgs.payoutPerTransaction' => $this->payout($payoutLimit, $creating ? 1 : 0),
            'incentiveTypeArgs.payoutPerProduct' => $this->payout($payoutLimit, $creating ? 1 : 0),
            'incentiveTypeArgs.payoutPerLead' => $this->payout($payoutLimit, 0),
            'incentiveTypeArgs.leadRequalificationDays' => (new ValidationSet())
                ->addValidation(fn() => (new IsWholeNumber(0, ProgramLimits::MAX_DAYS))->nullable()),
            // Read back from its config row as "" or "1", which the editor sends again on save.
            'incentiveTypeArgs.autoApprove' => (new ValidationSet())->addValidation(fn() => (new IsBoolean(true))->nullable()),
            'incentiveTypeArgs.activeConversionTypes' => (new ValidationSet())
                ->addValidation(fn() => IsListOf::ofText(255, 50)->nullable()),
            // Days until an engagement stops counting. 0 or an empty value clears the
            // expiry. Leaving it out, or sending null, keeps the saved one.
            'expirationDays' => (new ValidationSet())
                ->addValidation(fn() => (new IsWholeNumber(0, ProgramLimits::MAX_DAYS))->nullable()),
            'programGroupId' => (new ValidationSet())
                ->addValidation(fn() => (new IsWholeNumber(0, Limits::MAX_SAFE_INTEGER))->nullable()),
            // The whole enrollment list is replaced, so it has to be a list of ids.
            'collaboratorIds' => (new ValidationSet())->addValidation(fn() => IsListOf::ofIds(10000)->nullable()),
            'collaboratorGroupId' => (new ValidationSet())
                ->addValidation(fn() => (new IsWholeNumber(0, Limits::MAX_SAFE_INTEGER))->nullable()),
            'transactionCompilers' => (new ValidationSet())->addValidation(fn() => IsListOf::ofText(255, 50)->nullable()),
            'lineItemFilters' => (new ValidationSet())->addValidation(fn() => (new IsMap())->nullable()),
            'postConversionActions' => (new ValidationSet())->addValidation(fn() => (new IsListOf(null, 50))->nullable()),
            'engagementFilters' => (new ValidationSet())->addValidation(fn() => (new IsListOf(null, 50))->nullable()),
        ];
    }

    /**
     * A payout amount: a whole stored amount, bounded by the limit of the program's currency.
     *
     * @param callable(int): \Siren\Vendor\PHPNomad\Rest\Interfaces\Validation $payoutLimit Builds the check for a given minimum.
     */
    private function payout(callable $payoutLimit, int $minimum): ValidationSet
    {
        return (new ValidationSet())->addValidation(fn() => $payoutLimit($minimum));
    }

    /**
     * Reads a parameter that later code needs as text, or '' when it is anything else.
     * The validations report the wrong type. This only keeps the middleware
     * list from failing before they run.
     *
     * @param mixed $value
     */
    protected static function textOrEmpty($value): string
    {
        return is_string($value) ? $value : '';
    }
}
