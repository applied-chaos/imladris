<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Accounts\AvatarChoice;
use App\Accounts\Avatars;
use App\Accounts\InvalidAvatar;
use App\Data\AccountData;
use App\Http\Requests\UpdateAccountRequest;
use App\Http\Requests\UploadAvatarRequest;
use App\Models\Principal;
use App\Models\PrincipalKind;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class AccountController extends Controller
{
    public function __construct(private readonly Avatars $avatars) {}

    /**
     * The signed-in person's profile: chosen and sign-in names, the avatar in use, and their sign-in identities. People only.
     */
    #[Response(200, 'The profile', type: 'AccountData')]
    #[Response(403, 'Agents have no profile')]
    public function show(Request $request): AccountData
    {
        return $this->data($this->person($request));
    }

    /**
     * Change the chosen display name (`preferred_name`, null clears it) and which avatar is shown (`avatar_choice`).
     */
    #[Response(200, 'The updated profile', type: 'AccountData')]
    #[Response(403, 'Agents have no profile')]
    #[Response(422, 'Invalid name, or the chosen avatar does not exist')]
    public function update(UpdateAccountRequest $request): AccountData
    {
        $person = $this->person($request);

        if ($request->has('preferred_name')) {
            $name = $request->input('preferred_name');
            $person->forceFill(['preferred_name' => is_string($name) && trim($name) !== '' ? trim($name) : null])->save();
        }
        if ($request->has('avatar_choice')) {
            try {
                $this->avatars->choose($person, $request->enum('avatar_choice', AvatarChoice::class) ?? AvatarChoice::None);
            } catch (InvalidAvatar $e) {
                throw ValidationException::withMessages(['avatar_choice' => $e->getMessage()]);
            }
        }

        return $this->data($person);
    }

    /**
     * Upload the cropped square image (at most 5 MB). It is validated and re-encoded to a 256x256 WebP with no metadata, and becomes the avatar in use.
     */
    #[Response(201, 'The updated profile', type: 'AccountData')]
    #[Response(403, 'Agents have no profile')]
    #[Response(422, 'Not a usable raster image')]
    public function upload(UploadAvatarRequest $request): AccountData
    {
        $person = $this->person($request);
        $file = $request->file('image');
        $bytes = $file === null ? false : file_get_contents($file->getRealPath());

        try {
            $this->avatars->storeUpload($person, $bytes === false ? '' : $bytes);
        } catch (InvalidAvatar $e) {
            throw ValidationException::withMessages(['image' => $e->getMessage()]);
        }

        return $this->data($person);
    }

    /**
     * Remove the uploaded avatar; the sign-in provider's picture is used again if there is one, else initials.
     */
    #[Response(200, 'The updated profile', type: 'AccountData')]
    #[Response(403, 'Agents have no profile')]
    public function removeUpload(Request $request): AccountData
    {
        $person = $this->person($request);
        $this->avatars->removeUpload($person);

        return $this->data($person);
    }

    private function data(Principal $person): AccountData
    {
        return AccountData::fromPrincipal($person->refresh(), $this->avatars);
    }

    private function person(Request $request): Principal
    {
        $principal = $this->principal($request);
        if ($principal->kind !== PrincipalKind::Human) {
            throw new AccessDeniedHttpException('Agents have no profile');
        }

        return $principal;
    }
}
