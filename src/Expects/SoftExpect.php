<?php

namespace PrestaFlow\Library\Expects;

use UnexpectedValueException;

/**
 * Returned by Expect::soft(): the same assertions as Expect::that(), but a
 * mismatch is noted (Expect::takeSoftFailures()) instead of thrown, so the
 * it() goes on. The suite fails the test once, at its end, with every
 * mismatch. Errors that are not mismatches (timeouts, missing elements…)
 * still stop the test.
 */
class SoftExpect
{
    public function __construct(private Expect $expect)
    {
    }

    public function __call(string $name, array $arguments): mixed
    {
        Expect::$softMode = true;
        try {
            $result = $this->expect->$name(...$arguments);
        } catch (UnexpectedValueException $e) {
            Expect::recordSoftFailure($e->getMessage());

            return $this;
        } finally {
            Expect::$softMode = false;
        }

        if ($result instanceof Expect) {
            // Same value (fluent chain) or a sub-value (itsArrayElement): stay soft.
            return $result === $this->expect ? $this : new self($result);
        }

        return $result ?? $this;
    }
}
