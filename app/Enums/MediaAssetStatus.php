<?php

namespace App\Enums;

enum MediaAssetStatus: string
{
    case Pending = 'pending';
    case Uploading = 'uploading';
    case Uploaded = 'uploaded';
    case Processing = 'processing';
    case Ready = 'ready';
    case Failed = 'failed';
    case Deleted = 'deleted';

    public function canTransitionTo(self $status): bool
    {
        return match ($this) {
            self::Pending => in_array($status, [self::Uploading, self::Failed, self::Deleted], true),
            self::Uploading => in_array($status, [self::Uploaded, self::Ready, self::Failed], true),
            self::Uploaded => in_array($status, [self::Processing, self::Failed, self::Deleted], true),
            self::Processing => in_array($status, [self::Ready, self::Failed], true),
            self::Ready => $status === self::Deleted,
            self::Failed => in_array($status, [self::Pending, self::Processing, self::Ready, self::Deleted], true),
            self::Deleted => $status === self::Ready,
        };
    }
}
