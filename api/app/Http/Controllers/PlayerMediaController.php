<?php

namespace App\Http\Controllers;

use App\Models\MediaAsset;
use App\Models\TvDevice;
use App\Services\ManifestService;
use App\Services\MediaService;
use Illuminate\Http\Request;

final class PlayerMediaController extends Controller
{
    public function __construct(private MediaService $media, private ManifestService $manifest) {}

    public function download(Request $request, int $id)
    {
        $device = TvDevice::findOrFail((int) $request->query('device_id'));
        $asset = MediaAsset::findOrFail($id);
        $device->loadMissing('credential');
        abort_unless($device->status === 'active' && $device->credential?->revoked_at === null, 404, 'TV não autorizada.');
        abort_unless($this->manifest->assetAllowedForDevice($device, $asset), 404, 'Mídia não autorizada para esta TV.');

        return $this->media->download($asset);
    }
}
