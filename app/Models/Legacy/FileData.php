<?php

namespace App\Models\Legacy;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * App\Models\Legacy\FileData
 *
 * @property int $id
 * @property string $data
 * @property string $diskpath
 * @property FileInfo[] $fileinfos
 * @property-read Collection<int, FileInfo> $fileInfo
 * @property-read int|null $file_info_count
 *
 * @method static Builder|FileData newModelQuery()
 * @method static Builder|FileData newQuery()
 * @method static Builder|FileData query()
 * @method static Builder|FileData whereData($value)
 * @method static Builder|FileData whereDiskpath($value)
 * @method static Builder|FileData whereId($value)
 *
 * @mixin \Eloquent
 */
#[Fillable(['data', 'diskpath'])]
#[Table(name: 'filedata')]
#[WithoutTimestamps]
class FileData extends Model
{
    /**
     * @return HasMany<FileInfo, $this>
     */
    public function fileInfo(): HasMany
    {
        return $this->hasMany(FileInfo::class, 'data');
    }
}
