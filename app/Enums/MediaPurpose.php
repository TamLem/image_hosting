<?php

namespace App\Enums;

enum MediaPurpose: string
{
    case Product = 'product';
    case Variant = 'variant';
    case Logo = 'logo';
    case Banner = 'banner';
}
