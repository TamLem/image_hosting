<?php

namespace App\Enums;

enum MediaAssetStatus: string
{
    case Pending = 'pending';
    case Uploading = 'uploading';
    case Ready = 'ready';
    case Failed = 'failed';
    case Deleted = 'deleted';

    public function canTransitionTo(self $status): bool
    {
        return match ($this) {
            self::Pending => in_array($status, [self::Uploading, self::Failed, self::Deleted], true),
            self::Uploading => in_array($status, [self::Ready, self::Failed], true),
            self::Ready => $status === self::Deleted,
            self::Failed => in_array($status, [self::Pending, self::Deleted], true),
            self::Deleted => $status === self::Ready,
        };
    }
}
