<?php

declare(strict_types=1);

namespace App\Support\Files;

use App\Support\Database\CentralModel;

/**
 * Metadata of a platform (central) file. The bytes live on the private disk, never in MySQL (§10.11.4).
 *
 * @property string $id
 * @property string $disk
 * @property string $path
 * @property string $module
 * @property string|null $owner_type
 * @property string|null $owner_id
 * @property string $permissions_key
 * @property string $checksum_sha256
 * @property int $size_bytes
 * @property string $mime_type
 * @property string $extension
 * @property FileLifecycle $lifecycle_state
 * @property string $retention_class
 * @property string|null $created_by
 */
final class FileObject extends CentralModel
{
    use HasFileColumns;
}
