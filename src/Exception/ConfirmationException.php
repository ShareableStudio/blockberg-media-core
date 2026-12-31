<?php

/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

declare(strict_types=1);

namespace Blockberg\Media\Exception;

/** The user has to be asked first. Nothing was changed; the same request with `confirmed` goes on. */
final class ConfirmationException extends MediaException
{
    /**
     * @param non-empty-list<array<string, mixed>> $questions as the API shows them
     */
    public function __construct(
        public readonly array $questions,
    ) {
        parent::__construct('This has to be confirmed first.');
    }

    public function errorCode(): string
    {
        return 'needs_confirmation';
    }
}
