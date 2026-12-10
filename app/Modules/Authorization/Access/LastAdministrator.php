<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Access;

use LogicException;

/** The change would leave the school without anyone able to administer it (Q-147, P15-F10). */
final class LastAdministrator extends LogicException {}
