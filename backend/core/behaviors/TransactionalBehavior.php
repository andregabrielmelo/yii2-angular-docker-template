<?php

declare(strict_types=1);

namespace app\core\behaviors;

/**
 * Marks a behavior whose event handlers write other rows (PositionBehavior shifts its
 * neighbours). A record with one attached runs its insert, update and delete in a transaction
 * (ActiveRecord::isTransactional()), so the record and those rows change together or not at all.
 */
interface TransactionalBehavior {}
