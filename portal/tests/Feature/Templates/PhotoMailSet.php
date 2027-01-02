<?php

namespace Tests\Feature\Templates;

use App\Enums\PhotoStatus;
use App\Mail\PortalMail;
use App\Mail\ProfilePhotoMail;
use App\Models\ProfilePhoto;

/** رسائل الصورة الشخصية، من صورة مخترعة لا تُحفظ. في صنف يملك $pm و$ceo. */
trait PhotoMailSet
{
    /**
     * @return array<string, PortalMail>
     */
    protected function photoMails(): array
    {
        $photo = (new ProfilePhoto)->forceFill(['id' => 902, 'status' => PhotoStatus::Rejected, 'reason' => 'الصورة غير واضحة'])->setRelation('user', $this->pm);

        return [
            'photo.staff_submitted' => (new ProfilePhotoMail($photo, 'submitted', 'staff'))->greet($this->ceo),
            'photo.owner_approved' => (new ProfilePhotoMail($photo, 'approved', 'owner'))->greet($this->pm),
            'photo.owner_rejected' => (new ProfilePhotoMail($photo, 'rejected', 'owner'))->greet($this->pm),
        ];
    }
}
