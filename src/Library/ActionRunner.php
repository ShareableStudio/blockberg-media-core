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

use Blockberg\Media\Access\Access;
use Blockberg\Media\Access\DenyAll;
use Blockberg\Media\Exception\AccessDeniedException;

/**
 * The only place where an action is started, and so the only place where permission is checked.
 *
 * @internal
 */
final class ActionRunner
{
    private ?Services $services = null;

    /**
     * @param \Closure(): Services $makeServices called for the first action that is allowed, so a refused request
     *                                           touches no file
     */
    public function __construct(
        private readonly Access $access,
        private readonly \Closure $makeServices,
    ) {
    }

    /**
     * @throws AccessDeniedException
     */
    public function run(Action $action): mixed
    {
        $needs = $action->needs();
        if ($needs === []) {
            throw new \LogicException(sprintf('%s does not say which permission it needs.', $action::class));
        }

        foreach ($needs as [$permission, $path]) {
            if (!$this->access->allows($permission, $path)) {
                throw new AccessDeniedException($this->access instanceof DenyAll
                    ? 'Nobody may use this library yet. Give Config an access function that says who: access: fn () => isset($_SESSION[\'user_id\'])'
                    : 'You are not allowed to do this.');
            }
        }

        return $action->run($this->services ??= ($this->makeServices)());
    }
}
