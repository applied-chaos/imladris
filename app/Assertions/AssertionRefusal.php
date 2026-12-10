<?php

declare(strict_types=1);

namespace App\Assertions;

/** A change the Assertion's state forbids; `status` and `value` are what the API answers. */
enum AssertionRefusal: string
{
    case Withdrawn = 'assertion.withdrawn';
    case NotProposer = 'assertion.not_proposer';
    case NotAuthor = 'assertion.not_author';
    case LinkCycle = 'assertion.link_cycle';
    case Unsupported = 'assertion.unsupported';
    case AgentCannotReview = 'assertion.agent_cannot_review';

    public function status(): int
    {
        return match ($this) {
            self::Withdrawn => 409,
            self::NotProposer, self::NotAuthor, self::AgentCannotReview => 403,
            self::LinkCycle, self::Unsupported => 422,
        };
    }

    public function message(): string
    {
        return match ($this) {
            self::Withdrawn => 'This Assertion was withdrawn by its proposer and cannot be changed.',
            self::NotProposer => 'Only the Principal who proposed an Assertion may withdraw it.',
            self::NotAuthor => 'Only the Principal who proposed an Assertion, or a Reviewer, may add a Revision or an Assessment to it.',
            self::LinkCycle => 'A link would make this Assertion depend on itself, directly or through other Assertions.',
            self::Unsupported => 'An Assertion with no supporting link can only be assessed as unknown confidence.',
            self::AgentCannotReview => 'Agents never review: an Agent\'s work always waits for a person.',
        };
    }
}
