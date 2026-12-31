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

namespace Blockberg\Media\Library;

use Blockberg\Media\Exception\ConfirmationException;
use Blockberg\Media\Exception\FloeException;
use Blockberg\Media\Exception\MediaException;
use Blockberg\Media\Exception\RefusedException;
use Blockberg\Media\Floe\Answer;
use Blockberg\Media\Floe\BeforeDelete;
use Blockberg\Media\Floe\BeforeEdit;
use Blockberg\Media\Floe\BeforeMove;
use Blockberg\Media\Floe\BeforeRename;
use Blockberg\Media\Floe\BeforeUpload;
use Blockberg\Media\Floe\Floe;
use Blockberg\Media\Floe\Line;
use Blockberg\Media\Security\FileTypeGuard;
use Blockberg\Media\Storage\Storage;
use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Storage\StoredItem;

/**
 * Asks the floes before something is changed, and the library itself before files are deleted that nobody saw.
 *
 * Every method throws a RefusedException, or a ConfirmationException when the user did not confirm yet.
 *
 * @internal
 */
final class Hooks
{
    /**
     * @param list<Floe> $floes
     */
    public function __construct(
        private readonly array $floes,
        private readonly Storage $storage,
        private readonly FileTypeGuard $types,
    ) {
    }

    /**
     * @param list<StoredItem> $items
     */
    public function beforeDelete(array $items, bool $isConfirmed): void
    {
        $questions = $this->ask(BeforeDelete::class, static fn (BeforeDelete $floe): ?Answer => $floe->beforeDelete($items));
        $hidden = $isConfirmed ? 0 : array_sum(array_map($this->countHidden(...), $items));
        if ($hidden > 0) {
            $questions[] = [
                'text' => sprintf('This also deletes files of types that are not shown here: %d.', $hidden),
                'lines' => [],
                'button' => null,
                'code' => 'hidden_files',
                'count' => $hidden,
            ];
        }

        $this->confirm($questions, $isConfirmed);
    }

    public function beforeRename(StoredItem $item, StoragePath $to, bool $isConfirmed): void
    {
        $this->confirm($this->ask(BeforeRename::class, static fn (BeforeRename $floe): ?Answer => $floe->beforeRename($item, $to)), $isConfirmed);
    }

    /**
     * @param list<StoredItem> $items
     */
    public function beforeMove(array $items, StoragePath $folder, bool $isConfirmed): void
    {
        $this->confirm($this->ask(BeforeMove::class, static fn (BeforeMove $floe): ?Answer => $floe->beforeMove($items, $folder)), $isConfirmed);
    }

    public function beforeEdit(StoredItem $image, bool $isConfirmed): void
    {
        $this->confirm($this->ask(BeforeEdit::class, static fn (BeforeEdit $floe): ?Answer => $floe->beforeEdit($image)), $isConfirmed);
    }

    public function beforeUpload(StoragePath $file, string $mime, int $size): void
    {
        $this->ask(BeforeUpload::class, static function (BeforeUpload $floe) use ($file, $mime, $size): ?Answer {
            $answer = $floe->beforeUpload($file, $mime, $size);
            if ($answer !== null && !$answer->isRefusal) {
                throw new FloeException(sprintf('%s asks a question before an upload. It can only refuse one: Answer::refuse().', $floe::class));
            }

            return $answer;
        });
    }

    /**
     * Every floe is asked; the first refusal wins.
     *
     * @template T of Floe
     *
     * @param class-string<T>      $part
     * @param \Closure(T): ?Answer $question
     *
     * @return list<array<string, mixed>> the questions for the user
     */
    private function ask(string $part, \Closure $question): array
    {
        $refusal = null;
        $questions = [];
        foreach ($this->floes as $floe) {
            try {
                $answer = $floe instanceof $part ? $question($floe) : null;
            } catch (MediaException $error) {
                // Such as a path the floe made. It is a mistake for the log, not something the user did.
                throw new FloeException(sprintf('%s failed: %s', $floe::class, $error->getMessage()), 0, $error);
            }
            if ($answer?->isRefusal) {
                $refusal ??= $answer;
            } elseif ($answer !== null) {
                $questions[] = [
                    'text' => $answer->text,
                    'lines' => array_map(static fn (Line $line): array => ['text' => $line->text, 'url' => $line->url], $answer->lines),
                    'button' => $answer->button,
                ];
            }
        }

        return $refusal === null ? $questions : throw new RefusedException($refusal->text);
    }

    /**
     * @param list<array<string, mixed>> $questions
     */
    private function confirm(array $questions, bool $isConfirmed): void
    {
        if ($questions !== [] && !$isConfirmed) {
            throw new ConfirmationException($questions);
        }
    }

    /** Files of a type that is not allowed: nobody sees them in the library, so nobody would know that they go too. */
    private function countHidden(StoredItem $item): int
    {
        return $item->isFolder
            ? array_sum(array_map($this->countHidden(...), $this->storage->list($item->path)))
            : ($this->types->typeOf($item->path) === null ? 1 : 0);
    }
}
