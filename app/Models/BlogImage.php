<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Blogun kapak dışındaki resmi: yazının üstünde kapakla birlikte slider (panelde Kapak görseli › Ek resimler) */
class BlogImage extends Model
{
    /** @param  'sm'|null  $size */
    public function url(?string $size = null): ?string
    {
        return ActivityImage::mediaUrl($this->path, $size);
    }
}
