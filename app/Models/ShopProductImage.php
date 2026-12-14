<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShopProductImage extends Model
{
    /** @param  'sm'|null  $size  liste kartları için küçük kopya */
    public function url(?string $size = null): ?string
    {
        return ActivityImage::mediaUrl($this->path, $size);
    }
}
