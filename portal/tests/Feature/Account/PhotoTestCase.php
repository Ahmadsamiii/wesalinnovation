<?php

namespace Tests\Feature\Account;

use App\Enums\PortalSystem;
use App\Models\ProfilePhoto;
use App\Models\RoleAssignment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/** أساس اختبارات الصورة الشخصية: صور مصنوعة بالبايتات، وتخزين وهمي، وبريد وهمي. */
abstract class PhotoTestCase extends AccountTestCase
{
    protected const SECRET = 'GPS-SECRET-LOCATION';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
    }

    protected function hrOfficer(): User
    {
        $officer = User::factory()->create(['name' => 'مسؤولة موارد تجريبية', 'name_en' => 'Sample HR']);
        RoleAssignment::create(['user_id' => $officer->id, 'system' => PortalSystem::Hr, 'role' => 'hr_officer']);

        return $officer;
    }

    protected function png(int $side = 400, string $name = 'face.png'): UploadedFile
    {
        $chunk = fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $bytes = "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', $side, $side, 8, 2, 0, 0, 0))
            .$chunk('tEXt', 'Comment'."\0".self::SECRET).$chunk('IDAT', 'x').$chunk('IEND', '');

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    protected function jpeg(int $side = 400, string $name = 'face.jpg'): UploadedFile
    {
        $segment = fn (int $marker, string $data): string => "\xFF".chr($marker).pack('n', strlen($data) + 2).$data;
        $bytes = "\xFF\xD8".$segment(0xE0, "JFIF\0\x01\x01\0\0\x01\0\x01\0\0")
            .$segment(0xE1, "Exif\0\0".self::SECRET)
            .$segment(0xC0, pack('CnnC', 8, $side, $side, 1).pack('CCC', 1, 0x11, 0))
            ."\xFF\xDA\x00\x08\x01\x01\x00\x00\x3F\x00\x00\x00\xFF\xD9";

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    protected function upload(User $user, UploadedFile $file): TestResponse
    {
        return $this->signedIn($user)->post(route('account.photo.store'), ['photo' => $file]);
    }

    protected function pending(User $user): ProfilePhoto
    {
        return ProfilePhoto::where('user_id', $user->id)->where('status', 'pending')->latest('id')->firstOrFail();
    }

    /** يصير الرفع معتمدًا كأن مسؤولًا وافق عليه. */
    protected function approved(User $user, string $when = 'now'): ProfilePhoto
    {
        $photo = ProfilePhoto::create(['user_id' => $user->id, 'path' => 'profile-photos/'.$user->id.'/old.png', 'mime' => 'image/png', 'status' => 'approved']);
        Storage::disk('local')->put($photo->path, 'old');
        $photo->forceFill(['created_at' => $when])->save();

        return $photo;
    }
}
