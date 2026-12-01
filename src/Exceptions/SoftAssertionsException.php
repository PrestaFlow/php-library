<?php

namespace PrestaFlow\Library\Exceptions;

/**
 * Thrown at the end of an it() when Expect::soft() noted mismatches: one
 * failure that lists them all.
 */
class SoftAssertionsException extends \UnexpectedValueException implements ExceptionInterface
{
    /** @param list<string> $failures */
    public function __construct(public readonly array $failures)
    {
        parent::__construct(sprintf(
            "%d soft assertion%s failed:\n- %s",
            count($failures),
            count($failures) > 1 ? 's' : '',
            implode("\n- ", $failures)
        ));
    }
}
