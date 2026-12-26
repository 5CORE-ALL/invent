<?php

namespace App\Http\Controllers;

use App\Models\ChannelMaster;
use App\Models\User;
use App\Models\VideoAdAudienceOption;
use App\Models\VideoAdsHookOption;
use App\Models\VideoAdsMaster;
use App\Models\VideoAdsMasterCheckHistory;
use App\Models\VideoAdsMasterCreator;
use App\Models\VideoAdsMasterTiktokCreator;
use App\Support\DropboxSharedThumbnail;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class VideoAdsMasterController extends Controller
{
    /** Creator assignment timestamps are stored as California wall-clock time. */
    private const CREATOR_TZ = 'America/Los_Angeles';

    /** The Creator dropdown only offers these two names from the user table. */
    private const CREATOR_DROPDOWN_NAMES = ['Mariya', 'Rahul'];

    private const VIDEO_EXTENSIONS = ['mp4', 'webm', 'mov', 'm4v', 'ogg', 'ogv', 'mkv'];

    private const MAX_VIDEO_BYTES = 200 * 1024 * 1024;

    public function index()
    {
        return view('video-ads-master');
    }

    /**
     * Streams a short byte range of a Dropbox video with a real video content type.
     * Dropbox labels these files as application/json, so a <video> tag cannot
     * paint a frame unless the bytes are served from here.
     */
    public function media(Request $request)
    {
        $source = $this->allowedDropboxVideoUrl((string) $request->query('u', ''));
        abort_unless($source, 404);

        $range = $this->clampMediaRange($request->header('Range'));
        $ch = curl_init($source);
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 4,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_HTTPHEADER => [
                'Range: '.$range,
                'User-Agent: Mozilla/5.0',
            ],
            CURLOPT_TIMEOUT => 25,
            CURLOPT_CONNECTTIMEOUT => 8,
        ]);
        $raw = curl_exec($ch);
        $effective = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        $host = strtolower((string) parse_url($effective, PHP_URL_HOST));
        abort_unless($raw !== false && $this->isDropboxHost($host), 502);
        abort_unless(in_array($status, [200, 206], true), 502);

        $headerBlob = substr($raw, 0, $headerSize);
        $body = substr($raw, $headerSize);
        $contentRange = null;
        if (preg_match_all('/^content-range:\s*(.+)$/im', $headerBlob, $matches) && ! empty($matches[1])) {
            $ranges = $matches[1];
            $contentRange = trim((string) $ranges[array_key_last($ranges)]);
        }

        $headers = [
            'Content-Type' => $this->videoMime($source),
            'Accept-Ranges' => 'bytes',
            'Content-Length' => (string) strlen($body),
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ];
        if ($contentRange) {
            $headers['Content-Range'] = $contentRange;
            $status = 206;
        }

        return response($body, $status, $headers);
    }

    /**
     * Poster image for a Video Ads Master link. Shared Dropbox folders contain
     * an uploaded thumbnail next to each video; this returns that image.
     */
    public function thumb(Request $request)
    {
        $hooks = array_values(array_filter(array_map(
            static fn ($hook) => trim((string) $hook),
            explode('|', (string) $request->query('hooks', ''))
        )));

        $image = (new DropboxSharedThumbnail())->imageFor((string) $request->query('u', ''), $hooks);
        abort_unless($image, 404);

        return response($image['body'], 200, [
            'Content-Type' => $image['mime'],
            'Content-Length' => (string) strlen($image['body']),
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Shared Dropbox file links only. Folders and every other host are rejected. */
    private function allowedDropboxVideoUrl(string $url): ?string
    {
        $url = trim($url);
        if ($url === '' || preg_match('/[\r\n\s]/', $url) || ! preg_match('#^https://#i', $url)) {
            return null;
        }

        $parts = parse_url($url);
        if (! is_array($parts) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');
        if (! $this->isDropboxHost($host) || str_contains($path, '/scl/fo/') || str_contains($path, '/sh/')) {
            return null;
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $video = in_array($ext, ['mp4', 'webm', 'mov', 'm4v', 'ogg', 'ogv', 'mkv'], true);
        if (! $video && ! str_contains($path, '/scl/fi/')) {
            return null;
        }

        return \App\Support\VideoThumbnailUrl::normalize($url);
    }

    private function isDropboxHost(string $host): bool
    {
        return $host === 'dropbox.com'
            || $host === 'dropboxusercontent.com'
            || str_ends_with($host, '.dropbox.com')
            || str_ends_with($host, '.dropboxusercontent.com');
    }

    private function clampMediaRange(?string $range): string
    {
        $max = 2 * 1024 * 1024;
        if (! $range || ! preg_match('/bytes=(\d+)-(\d*)/i', $range, $m)) {
            return 'bytes=0-'.($max - 1);
        }

        $start = (int) $m[1];
        $end = $m[2] === '' ? $start + $max - 1 : (int) $m[2];
        if ($end < $start) {
            $end = $start;
        }
        if (($end - $start + 1) > $max) {
            $end = $start + $max - 1;
        }

        return 'bytes='.$start.'-'.$end;
    }

    private function videoMime(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);
        if (! is_string($path) || pathinfo($path, PATHINFO_EXTENSION) === '') {
            $path = $url;
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return match ($ext) {
            'webm' => 'video/webm',
            'mov' => 'video/quicktime',
            'ogg', 'ogv' => 'video/ogg',
            'mkv' => 'video/x-matroska',
            default => 'video/mp4',
        };
    }

    /**
     * Returns the full grid payload in one call:
     *   - rows              : video_ads_master records (with timestamps)
     *   - channels          : list of channels from channel_master (CHANNEL dropdown)
     *   - hook_options      : list of HOOK tags (from video_ads_hook_options,
     *                         seeded from any hooks already used on rows)
     *   - audience_options  : list of AUDIENCE tags (from video_ad_audience_options,
     *                         seeded from any audiences already used on rows)
     *   - users             : Creator dropdown options (Mariya, Rahul) from the user table
     *   - more_users        : all active users for the + picker
     *
     * The SKU/PARENT/GROUP column is just a fixed type selector now (SKU,
     * Parent, Group), so no lookup list is needed for it.
     */
    public function getData()
    {
        $rows = VideoAdsMaster::orderByDesc('id')->get();

        $channels = ChannelMaster::query()
            ->whereNotNull('channel')
            ->where('channel', '!=', '')
            ->orderBy('channel')
            ->pluck('channel')
            ->filter()
            ->unique()
            ->values();

        // Pull any hooks / audiences already stored on rows into the option
        // tables so the dropdowns reflect existing data, then collapse
        // "Foo Hook" / "Foo" pairs into a single video-hook type.
        $this->syncHookOptionsFromRows($rows);
        $this->dedupeHookOptions();
        $this->syncAudienceOptionsFromRows($rows);

        // Re-load rows after hook renames so the grid shows cleaned tags.
        $rows = VideoAdsMaster::orderByDesc('id')->get();

        return response()->json([
            'success'          => true,
            'rows'             => $this->attachCreators($rows),
            'channels'         => $channels,
            'hook_options'     => $this->hookOptionsPayload(),
            'audience_options' => $this->audienceOptionsPayload(),
            'users'            => $this->creatorUserOptions(),
            'more_users'       => $this->allCreatorUserOptions(),
        ]);
    }

    /**
     * Create a new row from the Add form. target_type is the only required
     * field; everything else is free-form text.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'target_type'  => 'required|in:sku,parent,group',
            'target_value' => 'nullable|string|max:255',
            'name'         => 'nullable|string|max:255',
            'channel'      => 'nullable|string|max:255',
            'audience'     => 'nullable|string',
            'hook_name'    => 'nullable|string',
            'hook'         => 'nullable|string',
            'link'         => 'nullable|string',
            'tiktok_link'  => 'nullable|string',
            'video'        => 'nullable|file|max:204800',
            'video_upload' => 'nullable|string|max:64',
            'tiktok_video_upload' => 'nullable|string|max:64',
        ]);

        // A brand-new row has an empty checklist, so neither a typed link nor an
        // uploaded video (which becomes the row's link) is allowed yet.
        if (trim((string) ($data['link'] ?? '')) !== '' || $this->hasVideoUpload($request)) {
            return $this->checklistLockedResponse();
        }

        unset($data['video'], $data['video_upload'], $data['tiktok_video_upload']);
        $row = VideoAdsMaster::create($data);
        $uploaded = $this->attachAssembledVideo($request, $row);
        if ($uploaded === null) {
            $uploaded = $this->attachAssembledVideo($request, $row, 'tiktok_link');
        }
        if ($uploaded !== null) {
            $this->deleteUploadedVideoFile($row);
            $this->deleteUploadedVideoFile($row, 'tiktok_link');
            $row->delete();

            return $uploaded;
        }

        return response()->json(['success' => true, 'row' => $this->presentRow($row->fresh())]);
    }

    /**
     * Update an existing row from the Edit form. Accepts any subset of
     * fields (all are optional / nullable) and writes them through.
     */
    public function update(Request $request, $id)
    {
        $row = VideoAdsMaster::findOrFail($id);

        $data = $request->validate([
            'target_type'  => 'sometimes|nullable|in:sku,parent,group',
            'target_value' => 'sometimes|nullable|string|max:255',
            'name'         => 'sometimes|nullable|string|max:255',
            'channel'      => 'sometimes|nullable|string|max:255',
            'audience'     => 'sometimes|nullable|string',
            'hook_name'    => 'sometimes|nullable|string',
            'hook'         => 'sometimes|nullable|string',
            'link'         => 'sometimes|nullable|string',
            'tiktok_link'  => 'sometimes|nullable|string',
            'video'        => 'nullable|file|max:204800',
            'video_upload' => 'nullable|string|max:64',
            'tiktok_video_upload' => 'nullable|string|max:64',
        ]);

        // Adding / changing a link needs at least CHECKLIST_LINK_MIN_POINTS checklist points ticked.
        // Clearing a link, or re-saving the same one, is always allowed.
        if (array_key_exists('link', $data)) {
            $newLink = trim((string) ($data['link'] ?? ''));
            $oldLink = trim((string) $row->link);
            if ($newLink !== '' && $newLink !== $oldLink && ! $this->linkUnlocked($row)) {
                return $this->checklistLockedResponse();
            }
        }
        // An uploaded video replaces the row's link, so it follows the same rule.
        if ($this->hasVideoUpload($request) && ! $this->linkUnlocked($row)) {
            return $this->checklistLockedResponse();
        }

        // A TikTok link removed or replaced by a typed one: drop the file the old one pointed to.
        if (array_key_exists('tiktok_link', $data) && trim((string) ($data['tiktok_link'] ?? '')) !== trim((string) $row->tiktok_link)) {
            $this->deleteUploadedVideoFile($row, 'tiktok_link');
        }

        unset($data['video'], $data['video_upload'], $data['tiktok_video_upload']);
        $row->fill($data)->save();
        $uploaded = $this->attachAssembledVideo($request, $row);
        if ($uploaded === null) {
            $uploaded = $this->attachAssembledVideo($request, $row, 'tiktok_link');
        }
        if ($uploaded !== null) {
            return $uploaded;
        }

        return response()->json(['success' => true, 'row' => $this->presentRow($row->fresh())]);
    }

    public function destroy($id)
    {
        $row = VideoAdsMaster::findOrFail($id);
        $this->deleteUploadedVideoFile($row);
        $this->deleteUploadedVideoFile($row, 'tiktok_link');
        VideoAdsMasterCreator::where('video_ads_master_id', $row->id)->delete();
        VideoAdsMasterTiktokCreator::where('video_ads_master_id', $row->id)->delete();
        $row->delete();

        return response()->json(['success' => true]);
    }

    public function bulkDestroy(Request $request)
    {
        $ids = $request->validate([
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'integer',
        ])['ids'];

        $rows = VideoAdsMaster::query()->whereIn('id', $ids)->get();
        foreach ($rows as $row) {
            $this->deleteUploadedVideoFile($row);
            $this->deleteUploadedVideoFile($row, 'tiktok_link');
            VideoAdsMasterCreator::where('video_ads_master_id', $row->id)->delete();
            VideoAdsMasterTiktokCreator::where('video_ads_master_id', $row->id)->delete();
            $row->delete();
        }

        return response()->json(['success' => true, 'deleted' => $rows->count()]);
    }

    /**
     * One piece of a video. The browser sends 512 KB pieces because PHP rejects
     * a whole video in a single request. The last piece marks the upload ready
     * for store() / update() to attach.
     */
    public function uploadVideoChunk(Request $request)
    {
        $uploadId = (string) $request->input('upload_id', '');
        $index = (int) $request->input('chunk_index', -1);
        $total = (int) $request->input('total_chunks', 0);
        $filename = (string) $request->input('filename', '');
        if (! preg_match('/^[a-f0-9]{32}$/', $uploadId) || $index < 0 || $total < 1 || $total > 500 || $index >= $total) {
            return response()->json(['success' => false, 'message' => 'Video upload was not accepted.'], 422);
        }

        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (! in_array($ext, self::VIDEO_EXTENSIONS, true)) {
            return response()->json(['success' => false, 'message' => 'Upload an mp4, webm, mov, or mkv video.'], 422);
        }

        $chunk = $request->file('chunk');
        if (! $chunk || ! $chunk->isValid()) {
            return response()->json(['success' => false, 'message' => 'A piece of the video did not upload. Try again.'], 422);
        }
        if ($chunk->getSize() > 1024 * 1024) {
            return response()->json(['success' => false, 'message' => 'A piece of the video is too large.'], 422);
        }

        $dir = $this->videoTempDir();
        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            return response()->json(['success' => false, 'message' => 'Could not store the video.'], 500);
        }

        $part = $dir.'/'.$uploadId.'.part';
        $metaPath = $part.'.json';
        if ($index === 0) {
            $this->purgeStaleVideoTemps($dir);
            @unlink($part);
            file_put_contents($metaPath, json_encode(['next' => 0, 'ext' => $ext, 'done' => false]));
        }

        $state = is_file($metaPath) ? json_decode((string) file_get_contents($metaPath), true) : null;
        if (! is_array($state) || (int) ($state['next'] ?? -1) !== $index || ($state['ext'] ?? '') !== $ext) {
            return response()->json(['success' => false, 'message' => 'Video upload was interrupted. Please try again.'], 409);
        }

        $in = fopen($chunk->getRealPath(), 'rb');
        $out = fopen($part, 'ab');
        if ($in === false || $out === false) {
            if (is_resource($in)) {
                fclose($in);
            }
            if (is_resource($out)) {
                fclose($out);
            }

            return response()->json(['success' => false, 'message' => 'Could not store the video.'], 500);
        }
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);
        clearstatcache(true, $part);

        if ((int) filesize($part) > self::MAX_VIDEO_BYTES) {
            @unlink($part);
            @unlink($metaPath);

            return response()->json(['success' => false, 'message' => 'Video must be 200 MB or smaller.'], 422);
        }

        $done = $index === $total - 1;
        file_put_contents($metaPath, json_encode(['next' => $index + 1, 'ext' => $ext, 'done' => $done]));

        return response()->json(['success' => true, 'done' => $done]);
    }

    /**
     * Plays a video uploaded from the Add / Edit form. The URL ends in the
     * file extension so the table thumbnail can show a frame of it.
     */
    public function uploadedFile(int $id, string $name)
    {
        $name = basename($name);
        abort_unless($this->isSafeVideoName($name), 404);

        $row = VideoAdsMaster::findOrFail($id);
        abort_unless(str_contains((string) $row->link, '/'.$name) || str_contains((string) $row->tiktok_link, '/'.$name), 404);

        $path = storage_path('app/video-ads/'.$name);
        abort_unless(is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => $this->videoMime($path),
            'Content-Disposition' => 'inline; filename="'.$name.'"',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Attach a video that arrived in pieces, or a single small file.
     *
     * @return \Illuminate\Http\JsonResponse|null
     */
    private function attachAssembledVideo(Request $request, VideoAdsMaster $row, string $column = 'link')
    {
        $uploadId = (string) $request->input($column === 'tiktok_link' ? 'tiktok_video_upload' : 'video_upload', '');
        if ($uploadId === '') {
            return $column === 'link' ? $this->attachUploadedVideo($request, $row) : null;
        }
        if (! preg_match('/^[a-f0-9]{32}$/', $uploadId)) {
            return response()->json(['success' => false, 'message' => 'Video upload was not accepted.'], 422);
        }

        $part = $this->videoTempDir().'/'.$uploadId.'.part';
        $metaPath = $part.'.json';
        $state = is_file($metaPath) ? json_decode((string) file_get_contents($metaPath), true) : null;
        $ext = strtolower((string) (is_array($state) ? ($state['ext'] ?? '') : ''));
        if (! is_array($state) || empty($state['done']) || ! is_file($part) || ! in_array($ext, self::VIDEO_EXTENSIONS, true)) {
            return response()->json(['success' => false, 'message' => 'The video upload did not finish. Please try again.'], 422);
        }

        $stored = $this->storeVideoFile($row, $part, $ext, true, $column);
        @unlink($metaPath);
        if ($stored !== null) {
            return $stored;
        }

        return null;
    }

    /**
     * Store an uploaded video and point the row link at it so the table
     * thumbnail uses the same frame preview as other video links.
     *
     * @return \Illuminate\Http\JsonResponse|null
     */
    private function attachUploadedVideo(Request $request, VideoAdsMaster $row)
    {
        $file = $request->file('video');
        if (! $file) {
            return null;
        }
        if (! $file->isValid()) {
            return response()->json([
                'success' => false,
                'message' => 'The video upload did not finish. Try a smaller file.',
            ], 422);
        }

        $ext = strtolower((string) ($file->getClientOriginalExtension() ?: $file->extension() ?: ''));
        if (! in_array($ext, self::VIDEO_EXTENSIONS, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Upload an mp4, webm, mov, or mkv video.',
            ], 422);
        }

        return $this->storeVideoFile($row, $file->getRealPath(), $ext, false);
    }

    /**
     * @return \Illuminate\Http\JsonResponse|null
     */
    private function storeVideoFile(VideoAdsMaster $row, string $source, string $ext, bool $move, string $column = 'link'): ?\Illuminate\Http\JsonResponse
    {
        $dir = storage_path('app/video-ads');
        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            return response()->json(['success' => false, 'message' => 'Could not store the video.'], 500);
        }

        $this->deleteUploadedVideoFile($row, $column);
        $name = $row->id.'-'.bin2hex(random_bytes(4)).'.'.$ext;
        $dest = $dir.'/'.$name;
        $stored = $move ? @rename($source, $dest) : @copy($source, $dest);
        if (! $stored) {
            $stored = @copy($source, $dest);
            if ($stored && $move) {
                @unlink($source);
            }
        }
        if (! $stored || ! is_file($dest)) {
            return response()->json(['success' => false, 'message' => 'Could not store the video.'], 500);
        }

        $row->{$column} = '/video-ads-master/file/'.$row->id.'/'.$name;
        $row->save();

        return null;
    }

    private function videoTempDir(): string
    {
        return storage_path('app/video-ads-tmp/'.(Auth::id() ?: 0));
    }

    private function purgeStaleVideoTemps(string $dir): void
    {
        foreach (glob($dir.'/*') ?: [] as $file) {
            if (is_file($file) && filemtime($file) < time() - 86400) {
                @unlink($file);
            }
        }
    }

    private function deleteUploadedVideoFile(VideoAdsMaster $row, string $column = 'link'): void
    {
        $name = $this->uploadedVideoName((string) $row->{$column});
        if ($name === null) {
            return;
        }

        // A duplicated row shares the file; the other column of this row may use it too.
        $otherColumn = $column === 'link' ? 'tiktok_link' : 'link';
        if ($this->uploadedVideoName((string) $row->{$otherColumn}) === $name) {
            return;
        }
        $stillUsed = VideoAdsMaster::query()
            ->where('id', '!=', $row->id)
            ->where(function ($q) use ($name) {
                $q->where('link', 'like', '%/'.$name)->orWhere('tiktok_link', 'like', '%/'.$name);
            })
            ->exists();
        if ($stillUsed) {
            return;
        }

        $path = storage_path('app/video-ads/'.$name);
        if (is_file($path)) {
            unlink($path);
        }
    }

    private function uploadedVideoName(string $link): ?string
    {
        if (! preg_match('#/video-ads-master/file/\d+/([A-Za-z0-9._-]+)$#', $link, $m)) {
            return null;
        }

        return $this->isSafeVideoName($m[1]) ? $m[1] : null;
    }

    private function isSafeVideoName(string $name): bool
    {
        return (bool) preg_match('/^\d+-[a-f0-9]+\.(mp4|webm|mov|m4v|ogg|ogv|mkv)$/i', $name);
    }

    /**
     * Duplicate an existing row. We use Eloquent's replicate() so every
     * fillable attribute is carried over (target_type, name, channel, audience,
     * hook_name, hook, link). The new row gets a fresh id + timestamps.
     */
    public function copy($id)
    {
        $original = VideoAdsMaster::findOrFail($id);

        $copy = $original->replicate();
        // A duplicated row starts life unchecked — the check state and its
        // audit fields are per-row and should not be carried over.
        $copy->is_checked    = false;
        $copy->checked_by    = null;
        $copy->checked_at    = null;
        $copy->ad_checked    = false;
        $copy->ad_checked_by = null;
        $copy->ad_checked_at = null;
        $copy->redo_checked      = false;
        $copy->redo_checked_by   = null;
        $copy->redo_checked_at   = null;
        $copy->redo_note         = null;
        $copy->redone_checked    = false;
        $copy->redone_checked_by = null;
        $copy->redone_checked_at = null;
        $copy->checklist         = null;
        $copy->checklist_notes   = null;
        $copy->save();

        return response()->json(['success' => true, 'row' => $this->presentRow($copy)]);
    }

    /**
     * Toggle (or explicitly set) the CHECK state of a row. Stamps the
     * acting user + time onto the row and appends an immutable entry to
     * video_ads_master_check_history so the full audit trail is preserved.
     */
    public function toggleCheck(Request $request, $id)
    {
        $row = VideoAdsMaster::findOrFail($id);

        // If the client sends an explicit `is_checked`, honour it; otherwise
        // flip whatever the current state is.
        $newState = $request->has('is_checked')
            ? $request->boolean('is_checked')
            : !$row->is_checked;

        $username = Auth::user()?->name ?? 'System';
        $now      = now();

        $row->is_checked = $newState;
        $row->checked_by = $newState ? $username : null;
        $row->checked_at = $newState ? $now : null;
        $row->save();

        VideoAdsMasterCheckHistory::create([
            'video_ads_master_id' => $row->id,
            'is_checked'          => $newState,
            'action'              => $newState ? 'checked' : 'unchecked',
            'username'            => $username,
            'created_at'          => $now,
        ]);

        return response()->json(['success' => true, 'row' => $row]);
    }

    /**
     * Toggle (or explicitly set) the AD state of a row. Stamps the acting
     * user + time onto the row so the grid can show who ticked the "ad"
     * checkbox and when.
     */
    public function toggleAdCheck(Request $request, $id)
    {
        $row = VideoAdsMaster::findOrFail($id);

        $newState = $request->has('ad_checked')
            ? $request->boolean('ad_checked')
            : !$row->ad_checked;

        $username = Auth::user()?->name ?? 'System';
        $now      = now();

        $row->ad_checked    = $newState;
        $row->ad_checked_by = $newState ? $username : null;
        $row->ad_checked_at = $newState ? $now : null;
        $row->save();

        return response()->json(['success' => true, 'row' => $row]);
    }

    /** Checklist points that must be ticked (out of CHECKLIST_TOTAL) before a link can be added. */
    private const CHECKLIST_TOTAL = 20;
    private const CHECKLIST_LINK_MIN_POINTS = 17;

    private function linkUnlocked(VideoAdsMaster $row): bool
    {
        return count($row->checklist ?? []) >= self::CHECKLIST_LINK_MIN_POINTS;
    }

    private function hasVideoUpload(Request $request): bool
    {
        return $request->hasFile('video') || (string) $request->input('video_upload', '') !== '';
    }

    private function checklistLockedResponse()
    {
        return response()->json([
            'success' => false,
            'message' => 'Complete at least ' . self::CHECKLIST_LINK_MIN_POINTS . ' of ' . self::CHECKLIST_TOTAL . ' checklist points before adding a link.',
        ], 422);
    }

    /**
     * Save the video-quality checklist for a row. The client sends the list
     * of ticked checkpoint numbers (1-20).
     */
    public function saveChecklist(Request $request, $id)
    {
        $data = $request->validate([
            'checklist'   => 'nullable|array',
            'checklist.*' => 'integer|min:1|max:20',
            'notes'       => 'nullable|array',
            'notes.*'     => 'nullable|string|max:2000',
        ]);

        $row = VideoAdsMaster::findOrFail($id);

        $items = collect($data['checklist'] ?? [])->map(fn ($n) => (int) $n)->unique()->sort()->values()->all();
        $row->checklist = $items;

        // Keep only non-empty notes for checkpoints 1-20.
        $notes = [];
        foreach (($data['notes'] ?? []) as $no => $text) {
            $no   = (int) $no;
            $text = trim((string) $text);
            if ($no >= 1 && $no <= 20 && $text !== '') {
                $notes[$no] = $text;
            }
        }
        $row->checklist_notes = $notes ?: null;
        $row->save();

        return response()->json(['success' => true, 'row' => $row]);
    }

    /** REDO checkbox: same behaviour as AD (stamps the acting user + time). */
    public function toggleRedo(Request $request, $id)
    {
        $request->validate(['redo_note' => 'nullable|string|max:2000']);

        $row = VideoAdsMaster::findOrFail($id);

        $newState = $request->has('redo_checked')
            ? $request->boolean('redo_checked')
            : ! $row->redo_checked;

        $username = Auth::user()?->name ?? 'System';

        // Once ticked, only the user who ticked REDO may edit its note or remove it.
        if ($row->redo_checked && $row->redo_checked_by && $row->redo_checked_by !== $username) {
            return response()->json([
                'success' => false,
                'message' => "Only {$row->redo_checked_by} can change this redo.",
            ], 403);
        }

        // Editing the note of an existing tick keeps the original stamp (user + time).
        $alreadyMine = $row->redo_checked && $newState;

        $row->redo_checked    = $newState;
        $row->redo_checked_by = $newState ? ($alreadyMine ? $row->redo_checked_by : $username) : null;
        $row->redo_checked_at = $newState ? ($alreadyMine ? $row->redo_checked_at : now()) : null;
        // The note belongs to the redo mark: keep what was typed, clear it on uncheck.
        $note = trim((string) $request->input('redo_note', ''));
        $row->redo_note = $newState && $note !== '' ? $note : null;
        $row->save();

        return response()->json(['success' => true, 'row' => $row]);
    }

    /** REDONE checkbox: same behaviour as AD (stamps the acting user + time). */
    public function toggleRedone(Request $request, $id)
    {
        return $this->toggleStamped($request, $id, 'redone_checked');
    }

    /**
     * Toggle (or explicitly set) a "<flag>" checkbox and stamp "<flag>_by" / "<flag>_at".
     */
    private function toggleStamped(Request $request, $id, string $flag)
    {
        $row = VideoAdsMaster::findOrFail($id);

        $newState = $request->has($flag)
            ? $request->boolean($flag)
            : ! $row->{$flag};

        $row->{$flag} = $newState;
        $row->{$flag.'_by'} = $newState ? (Auth::user()?->name ?? 'System') : null;
        $row->{$flag.'_at'} = $newState ? now() : null;
        $row->save();

        return response()->json(['success' => true, 'row' => $row]);
    }

    /**
     * Replace the Creator list on a row with the given user ids.
     * Newly added users are stamped with the current California datetime.
     * Users who were already on the row keep their original created time.
     */
    public function syncCreators(Request $request, $id)
    {
        return $this->syncCreatorList($request, $id, false);
    }

    /** Same as syncCreators for the T Creator column (the TikTok video's creators). */
    public function syncTiktokCreators(Request $request, $id)
    {
        return $this->syncCreatorList($request, $id, true);
    }

    private function syncCreatorList(Request $request, $id, bool $tiktok)
    {
        $model = $tiktok ? VideoAdsMasterTiktokCreator::class : VideoAdsMasterCreator::class;
        $row = VideoAdsMaster::findOrFail($id);

        $data = $request->validate([
            'user_ids'   => 'present|array',
            'user_ids.*' => 'integer|distinct',
        ]);

        $userIds = collect($data['user_ids'])
            ->map(fn ($userId) => (int) $userId)
            ->unique()
            ->values();

        $validIds = User::withTrashed()
            ->whereIn('id', $userIds)
            ->pluck('id')
            ->map(fn ($userId) => (int) $userId)
            ->all();

        if (count($validIds) !== $userIds->count()) {
            return response()->json([
                'success' => false,
                'message' => 'One or more users were not found.',
            ], 422);
        }

        $nowPt = Carbon::now(self::CREATOR_TZ)->format('Y-m-d H:i:s');

        DB::transaction(function () use ($row, $validIds, $nowPt, $model) {
            $existing = $model::where('video_ads_master_id', $row->id)
                ->get()
                ->keyBy(fn ($creator) => (int) $creator->user_id);

            foreach ($validIds as $userId) {
                if ($existing->has($userId)) {
                    continue;
                }
                $model::create([
                    'video_ads_master_id' => $row->id,
                    'user_id'             => $userId,
                    'created_at'          => $nowPt,
                ]);
            }

            $remove = $model::where('video_ads_master_id', $row->id);
            if ($validIds === []) {
                $remove->delete();
            } else {
                $remove->whereNotIn('user_id', $validIds)->delete();
            }
        });

        if (! $tiktok && ! $row->creators_initialized) {
            $row->creators_initialized = true;
            $row->save();
        }

        return response()->json([
            'success'  => true,
            'creators' => $this->creatorsForRow($row->id, $tiktok),
        ]);
    }

    /**
     * Return the full check/uncheck audit trail for a row, newest first.
     */
    public function checkHistory($id)
    {
        $row = VideoAdsMaster::findOrFail($id);

        $history = $row->checkHistory()->get()->map(function ($h) {
            return [
                'action'     => $h->action,
                'is_checked' => (bool) $h->is_checked,
                'username'   => $h->username,
                'created_at' => optional($h->created_at)->format('Y-m-d H:i:s'),
            ];
        });

        return response()->json(['success' => true, 'history' => $history]);
    }

    /**
     * Create (or no-op upsert) an AUDIENCE option. Used by both the Manage
     * Audiences modal and the inline "type a new tag" Select2 flow.
     */
    public function storeAudienceOption(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
        ]);

        $name = trim($data['name']);
        if ($name === '') {
            return response()->json(['success' => false, 'message' => 'Name is empty.'], 422);
        }

        $option = VideoAdAudienceOption::firstOrCreate(
            ['name' => $name],
            ['is_default' => false]
        );

        return response()->json([
            'success' => true,
            'option'  => $option->only(['id', 'name']),
            'options' => $this->audienceOptionsPayload(),
        ]);
    }

    /**
     * Rename an AUDIENCE option and rewrite every row that uses the old
     * name so tags stay consistent across the grid.
     */
    public function updateAudienceOption(Request $request, $id)
    {
        $option = VideoAdAudienceOption::findOrFail($id);

        $data = $request->validate([
            'name' => 'required|string|max:255',
        ]);

        $newName = trim($data['name']);
        if ($newName === '') {
            return response()->json(['success' => false, 'message' => 'Name is empty.'], 422);
        }

        $exists = VideoAdAudienceOption::where('name', $newName)
            ->where('id', '!=', $option->id)
            ->exists();
        if ($exists) {
            return response()->json(['success' => false, 'message' => 'That audience already exists.'], 422);
        }

        $oldName = $option->name;
        if ($oldName === $newName) {
            return response()->json([
                'success' => true,
                'option'  => $option->only(['id', 'name']),
                'options' => $this->audienceOptionsPayload(),
            ]);
        }

        DB::transaction(function () use ($option, $oldName, $newName) {
            $option->name = $newName;
            $option->save();

            // Rewrite tags on every row that contains the old name.
            VideoAdsMaster::whereNotNull('audience')
                ->where('audience', '!=', '')
                ->orderBy('id')
                ->chunkById(200, function ($rows) use ($oldName, $newName) {
                    foreach ($rows as $row) {
                        $tags = $this->splitTagNames($row->audience);
                        if (!in_array($oldName, $tags, true)) {
                            continue;
                        }
                        $tags = array_map(
                            fn ($t) => $t === $oldName ? $newName : $t,
                            $tags
                        );
                        // De-dupe while preserving order.
                        $tags = array_values(array_unique($tags));
                        $row->audience = $this->joinTagNames($tags);
                        $row->save();
                    }
                });
        });

        return response()->json([
            'success' => true,
            'option'  => $option->fresh()->only(['id', 'name']),
            'options' => $this->audienceOptionsPayload(),
        ]);
    }

    /**
     * Delete an AUDIENCE option and strip that tag from every row that
     * currently uses it.
     */
    public function destroyAudienceOption($id)
    {
        $option = VideoAdAudienceOption::findOrFail($id);
        $name   = $option->name;

        DB::transaction(function () use ($option, $name) {
            $option->delete();

            VideoAdsMaster::whereNotNull('audience')
                ->where('audience', '!=', '')
                ->orderBy('id')
                ->chunkById(200, function ($rows) use ($name) {
                    foreach ($rows as $row) {
                        $tags = $this->splitTagNames($row->audience);
                        if (!in_array($name, $tags, true)) {
                            continue;
                        }
                        $tags = array_values(array_filter($tags, fn ($t) => $t !== $name));
                        $row->audience = $this->joinTagNames($tags);
                        $row->save();
                    }
                });
        });

        return response()->json([
            'success' => true,
            'options' => $this->audienceOptionsPayload(),
        ]);
    }

    /**
     * Persist a HOOK option (create or upsert-by-name). Accepts optional
     * default `hook` (message) and `link` values which the form can use to
     * auto-fill those fields when a single hook tag is picked.
     *
     * Behaviour:
     *   - The `hook` / `link` fields are only updated when the request
     *     actually sends them. That way the inline cell-create flow (which
     *     posts just the name) doesn't wipe defaults set via the modal.
     */
    public function storeHookOption(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'hook' => 'nullable|string',
            'link' => 'nullable|string',
        ]);

        $name = $this->stripHookSuffix($data['name']);
        if ($name === '') {
            return response()->json(['success' => false, 'message' => 'Name is empty.'], 422);
        }

        $option = VideoAdsHookOption::firstOrCreate(['name' => $name]);

        // Only overwrite hook/link if the request actually carried them.
        $dirty = false;
        if ($request->has('hook')) { $option->hook = $data['hook'] ?? null; $dirty = true; }
        if ($request->has('link')) { $option->link = $data['link'] ?? null; $dirty = true; }
        if ($dirty) {
            $option->save();
        }

        return response()->json([
            'success' => true,
            'name'    => $option->name,
            'option'  => $option->only(['id', 'name', 'hook', 'link']),
            'options' => $this->hookOptionsPayload(),
        ]);
    }

    /**
     * Rename / update a HOOK option (defaults included) and rewrite every
     * row that uses the old name so tags stay consistent across the grid.
     */
    public function updateHookOption(Request $request, $id)
    {
        $option = VideoAdsHookOption::findOrFail($id);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'hook' => 'nullable|string',
            'link' => 'nullable|string',
        ]);

        $newName = $this->stripHookSuffix($data['name']);
        if ($newName === '') {
            return response()->json(['success' => false, 'message' => 'Name is empty.'], 422);
        }

        $exists = VideoAdsHookOption::where('name', $newName)
            ->where('id', '!=', $option->id)
            ->exists();
        if ($exists) {
            return response()->json(['success' => false, 'message' => 'That hook already exists.'], 422);
        }

        $oldName = $option->name;

        DB::transaction(function () use ($option, $oldName, $newName, $request, $data) {
            $option->name = $newName;
            if ($request->has('hook')) {
                $option->hook = $data['hook'] ?? null;
            }
            if ($request->has('link')) {
                $option->link = $data['link'] ?? null;
            }
            $option->save();

            if ($oldName === $newName) {
                return;
            }

            VideoAdsMaster::whereNotNull('hook_name')
                ->where('hook_name', '!=', '')
                ->orderBy('id')
                ->chunkById(200, function ($rows) use ($oldName, $newName) {
                    foreach ($rows as $row) {
                        $tags = $this->splitTagNames($row->hook_name);
                        if (!in_array($oldName, $tags, true)) {
                            continue;
                        }
                        $tags = array_map(
                            fn ($t) => $t === $oldName ? $newName : $t,
                            $tags
                        );
                        $tags = array_values(array_unique($tags));
                        $row->hook_name = $this->joinTagNames($tags);
                        $row->save();
                    }
                });
        });

        return response()->json([
            'success' => true,
            'name'    => $option->fresh()->name,
            'option'  => $option->fresh()->only(['id', 'name', 'hook', 'link']),
            'options' => $this->hookOptionsPayload(),
        ]);
    }

    /**
     * Delete a HOOK option and strip that tag from every row that uses it.
     */
    public function destroyHookOption($id)
    {
        $option = VideoAdsHookOption::findOrFail($id);
        $name   = $option->name;

        DB::transaction(function () use ($option, $name) {
            $option->delete();

            VideoAdsMaster::whereNotNull('hook_name')
                ->where('hook_name', '!=', '')
                ->orderBy('id')
                ->chunkById(200, function ($rows) use ($name) {
                    foreach ($rows as $row) {
                        $tags = $this->splitTagNames($row->hook_name);
                        if (!in_array($name, $tags, true)) {
                            continue;
                        }
                        $tags = array_values(array_filter($tags, fn ($t) => $t !== $name));
                        $row->hook_name = $this->joinTagNames($tags);
                        $row->save();
                    }
                });
        });

        return response()->json([
            'success' => true,
            'options' => $this->hookOptionsPayload(),
        ]);
    }

    /**
     * Stream every row of `video_ads_master` as a CSV file using the exact
     * same headers as the import / sample-csv flow, so a user can
     * export → edit in Excel → re-import without any column gymnastics.
     *
     * The `id` and timestamps are deliberately omitted so re-importing
     * always creates new rows (the importer has no upsert key).
     */
    public function export()
    {
        // First 7 columns match Import; the rest (who marked what, and when) are ignored by Import.
        $headers = [
            'target_type', 'name', 'channel', 'audience', 'hook_name', 'hook', 'link',
            'checked', 'checked_by', 'checked_at',
            'ad', 'ad_by', 'ad_at',
            'redo', 'redo_by', 'redo_at', 'redo_note',
            'redone', 'redone_by', 'redone_at',
        ];

        $filename = 'video-ads-master-' . date('Ymd-His') . '.csv';

        $callback = function () use ($headers) {
            $out = fopen('php://output', 'w');
            // BOM so Excel opens UTF-8 CSVs without mojibake.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers);

            // Stream in chunks to keep memory flat even on large tables.
            VideoAdsMaster::orderBy('id')->chunk(500, function ($rows) use ($out, $headers) {
                foreach ($rows as $row) {
                    fputcsv($out, [
                        $row->target_type,
                        $row->name,
                        $row->channel,
                        $row->audience,
                        $row->hook_name,
                        $row->hook,
                        $row->link,
                        $row->is_checked ? 'Yes' : 'No',
                        $row->is_checked ? $row->checked_by : '',
                        $row->is_checked ? $row->checked_at : '',
                        $row->ad_checked ? 'Yes' : 'No',
                        $row->ad_checked ? $row->ad_checked_by : '',
                        $row->ad_checked ? $row->ad_checked_at : '',
                        $row->redo_checked ? 'Yes' : 'No',
                        $row->redo_checked ? $row->redo_checked_by : '',
                        $row->redo_checked ? $row->redo_checked_at : '',
                        $row->redo_checked ? $row->redo_note : '',
                        $row->redone_checked ? 'Yes' : 'No',
                        $row->redone_checked ? $row->redone_checked_by : '',
                        $row->redone_checked ? $row->redone_checked_at : '',
                    ]);
                }
            });

            fclose($out);
        };

        return response()->streamDownload($callback, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Download a CSV template with the exact column headers used by the
     * import flow, plus three example rows so the user can see the expected
     * shape of each field.
     */
    public function sampleCsv()
    {
        $headers = ['target_type', 'name', 'channel', 'audience', 'hook_name', 'hook', 'link'];

        $rows = [
            ['sku',    'Drum Mic',       'B2B',      'Drummers / Studios',     'Curiosity Hook',  'Hear the difference in 5 seconds.',   'https://example.com/drum-mic'],
            ['parent', 'Guitar Family',  'Facebook', 'Hobbyist musicians',     'Pain Point',      'Tired of cables that crackle?',       'https://example.com/guitar'],
            ['group',  'Recording Gear', 'YouTube',  'Pro producers / labels', 'Story Hook',      'What is inside our flagship kit?',    'https://example.com/recording-gear'],
        ];

        $callback = function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $headers);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        };

        return response()->streamDownload($callback, 'video-ads-master-sample.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Import rows from a CSV file. Expected header row:
     *     target_type, name, channel, audience, hook_name, hook, link
     *
     * Rules:
     *   - target_type is required on every row; must be sku / parent / group.
     *   - Empty optional cells become NULL.
     *   - Each row creates a new record (no upsert key — duplicates allowed).
     *
     * Validation note: Laravel's `mimes:csv,txt` rule checks the *guessed*
     * MIME type, which is unreliable for CSVs in the wild (Excel saves as
     * application/vnd.ms-excel, Numbers / curl as text/plain, etc.). We
     * check the extension ourselves so every reasonable CSV gets through.
     */
    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|file|max:5120',
        ]);

        $file = $request->file('file');
        $ext  = strtolower((string) $file->getClientOriginalExtension());
        if (!in_array($ext, ['csv', 'txt'], true)) {
            return response()->json([
                'success' => false,
                'message' => "Only .csv or .txt files are supported (got '." . $ext . "').",
            ], 422);
        }

        $path = $file->getRealPath();
        if (!$path) {
            return response()->json(['success' => false, 'message' => 'Uploaded file has no readable path.'], 422);
        }

        $handle = @fopen($path, 'r');
        if (!$handle) {
            return response()->json(['success' => false, 'message' => 'Unable to open uploaded file.'], 422);
        }

        $expected = ['target_type', 'name', 'channel', 'audience', 'hook_name', 'hook', 'link'];

        $headers = fgetcsv($handle);
        if (!$headers) {
            fclose($handle);
            return response()->json(['success' => false, 'message' => 'CSV is empty.'], 422);
        }

        // Strip UTF-8 BOM (the Export endpoint writes one, and Excel does too)
        // from the very first header cell so it doesn't break header matching.
        if (isset($headers[0])) {
            $headers[0] = preg_replace('/^\xEF\xBB\xBF/u', '', (string) $headers[0]);
        }

        $headers = array_map(fn($h) => strtolower(trim((string) $h)), $headers);

        // Index lookup: header name → column position. Unknown headers are ignored.
        $idx = [];
        foreach ($expected as $name) {
            $pos = array_search($name, $headers, true);
            $idx[$name] = $pos === false ? null : $pos;
        }

        if ($idx['target_type'] === null) {
            fclose($handle);
            return response()->json([
                'success' => false,
                'message' => 'Required column "target_type" not found. Expected headers: ' . implode(', ', $expected),
            ], 422);
        }

        $validTypes = ['sku', 'parent', 'group'];
        $created    = 0;
        $skipped    = 0;
        $errors     = [];
        $lineNum    = 1; // header was line 1

        while (($row = fgetcsv($handle)) !== false) {
            $lineNum++;
            if (count($row) === 1 && trim((string) $row[0]) === '') {
                continue; // blank line
            }

            $get = function ($field) use ($row, $idx) {
                if ($idx[$field] === null) return null;
                $v = $row[$idx[$field]] ?? null;
                $v = is_string($v) ? trim($v) : $v;
                return ($v === '' || $v === null) ? null : $v;
            };

            $type = strtolower((string) $get('target_type'));

            if (!in_array($type, $validTypes, true)) {
                $skipped++;
                $errors[] = "Row {$lineNum}: invalid target_type '" . ($get('target_type') ?? '') . "' (must be sku / parent / group)";
                continue;
            }

            try {
                VideoAdsMaster::create([
                    'target_type' => $type,
                    'name'        => $get('name'),
                    'channel'     => $get('channel'),
                    'audience'    => $get('audience'),
                    'hook_name'   => $get('hook_name'),
                    'hook'        => $get('hook'),
                    // Imported rows start with an empty checklist, so links are
                    // not imported; add them once enough checklist points are ticked.
                    'link'        => null,
                ]);
                $created++;
            } catch (\Throwable $e) {
                $skipped++;
                $errors[] = "Row {$lineNum}: " . $e->getMessage();
            }
        }
        fclose($handle);

        return response()->json([
            'success' => true,
            'created' => $created,
            'skipped' => $skipped,
            'errors'  => array_slice($errors, 0, 20),
        ]);
    }

    /**
     * Seed video_ads_hook_options from any hook tags already stored on
     * video_ads_master rows, so the dropdown reflects existing data.
     */
    private function syncHookOptionsFromRows($rows): void
    {
        $seen = [];
        foreach ($rows as $row) {
            foreach ($this->splitTagNames($row->hook_name ?? null) as $name) {
                $clean = $this->stripHookSuffix($name);
                // Option names live in a varchar(255) column; a longer value
                // (e.g. a pasted paragraph) would throw and break the page.
                if ($clean !== '' && mb_strlen($clean) <= 255) {
                    $seen[$clean] = true;
                }
            }
        }

        foreach (array_keys($seen) as $name) {
            try {
                VideoAdsHookOption::firstOrCreate(['name' => $name]);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * Seed video_ad_audience_options from any audience tags already stored
     * on video_ads_master rows, so the dropdown reflects existing data.
     */
    private function syncAudienceOptionsFromRows($rows): void
    {
        $seen = [];
        foreach ($rows as $row) {
            foreach ($this->splitTagNames($row->audience ?? null) as $name) {
                // Option names live in a varchar(255) column; a longer value
                // (e.g. a copied audience description) would throw and
                // break the whole page load.
                if (mb_strlen($name) <= 255) {
                    $seen[$name] = true;
                }
            }
        }

        foreach (array_keys($seen) as $name) {
            try {
                VideoAdAudienceOption::firstOrCreate(
                    ['name' => $name],
                    ['is_default' => false]
                );
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    private function hookOptionsPayload()
    {
        return VideoAdsHookOption::orderBy('name')->get(['id', 'name', 'hook', 'link']);
    }

    private function audienceOptionsPayload()
    {
        return VideoAdAudienceOption::orderBy('is_default', 'desc')
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * Split a stored multi-tag cell into individual tags.
     * Multi-select is stored pipe-delimited ("A | B"); plain strings
     * (including ones with commas) stay as a single tag.
     */
    private function splitTagNames(?string $value): array
    {
        if ($value === null) {
            return [];
        }
        $value = trim($value);
        if ($value === '') {
            return [];
        }

        if (str_starts_with($value, '[')) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                return array_values(array_filter(array_map(
                    fn ($v) => trim((string) $v),
                    $decoded
                )));
            }
        }

        if (str_contains($value, '|')) {
            return array_values(array_filter(array_map('trim', explode('|', $value))));
        }

        return [$value];
    }

    private function joinTagNames(array $tags): ?string
    {
        $tags = array_values(array_filter(array_map(
            fn ($t) => trim((string) $t),
            $tags
        )));

        return $tags === [] ? null : implode(' | ', $tags);
    }

    /** Drop a trailing " Hook" from option names for cleaner labels. */
    private function stripHookSuffix(?string $name): string
    {
        $name = trim((string) $name);
        $stripped = preg_replace('/\s+hook$/i', '', $name);
        $stripped = trim((string) $stripped);

        return $stripped !== '' ? $stripped : $name;
    }

    /**
     * Collapse duplicate hook types ("Content Creator" vs "Content Creator Hook")
     * into one option and rewrite row tags to the cleaned name.
     */
    private function dedupeHookOptions(): void
    {
        $options = VideoAdsHookOption::orderBy('id')->get();
        $keepers = []; // lowercased clean name => keeper model

        foreach ($options as $option) {
            $clean = $this->stripHookSuffix($option->name);
            if ($clean === '') {
                continue;
            }
            $key = mb_strtolower($clean);

            if (!isset($keepers[$key])) {
                if ($option->name !== $clean) {
                    $conflict = VideoAdsHookOption::where('name', $clean)
                        ->where('id', '!=', $option->id)
                        ->first();
                    if ($conflict) {
                        $this->rewriteHookTagOnRows($option->name, $clean);
                        if (!$conflict->hook && $option->hook) {
                            $conflict->hook = $option->hook;
                        }
                        if (!$conflict->link && $option->link) {
                            $conflict->link = $option->link;
                        }
                        $conflict->save();
                        $option->delete();
                        $keepers[$key] = $conflict;
                        continue;
                    }

                    $oldName = $option->name;
                    $option->name = $clean;
                    $option->save();
                    $this->rewriteHookTagOnRows($oldName, $clean);
                }
                $keepers[$key] = $option;
                continue;
            }

            $keeper = $keepers[$key];
            $this->rewriteHookTagOnRows($option->name, $keeper->name);
            if (!$keeper->hook && $option->hook) {
                $keeper->hook = $option->hook;
            }
            if (!$keeper->link && $option->link) {
                $keeper->link = $option->link;
            }
            $keeper->save();
            if ((int) $option->id !== (int) $keeper->id) {
                $option->delete();
            }
        }
    }

    private function rewriteHookTagOnRows(string $oldName, string $newName): void
    {
        if ($oldName === $newName || $oldName === '') {
            return;
        }

        VideoAdsMaster::whereNotNull('hook_name')
            ->where('hook_name', '!=', '')
            ->orderBy('id')
            ->chunkById(200, function ($rows) use ($oldName, $newName) {
                foreach ($rows as $row) {
                    $tags = $this->splitTagNames($row->hook_name);
                    if (!in_array($oldName, $tags, true)) {
                        continue;
                    }
                    $tags = array_map(
                        fn ($t) => $t === $oldName ? $newName : $this->stripHookSuffix($t),
                        $tags
                    );
                    $tags = array_values(array_unique(array_filter($tags)));
                    $row->hook_name = $this->joinTagNames($tags);
                    $row->save();
                }
            });
    }

    /**
     * Attach the Creator list (user name + California created time) to each row.
     */
    private function attachCreators($rows)
    {
        $grouped = $this->creatorsGrouped($rows->pluck('id'));
        $tGrouped = $this->creatorsGrouped($rows->pluck('id'), true);

        return $rows->map(function ($row) use ($grouped, $tGrouped) {
            $data = $row->toArray();
            $data['creators'] = $grouped[$row->id] ?? [];
            $data['t_creators'] = $tGrouped[$row->id] ?? [];

            return $data;
        })->values();
    }

    private function presentRow(VideoAdsMaster $row): array
    {
        $data = $row->toArray();
        $data['creators'] = $this->creatorsForRow($row->id);
        $data['t_creators'] = $this->creatorsForRow($row->id, true);

        return $data;
    }

    private function creatorsForRow(int $rowId, bool $tiktok = false): array
    {
        $grouped = $this->creatorsGrouped(collect([$rowId]), $tiktok);

        return $grouped[$rowId] ?? [];
    }

    /**
     * @param  \Illuminate\Support\Collection|array  $rowIds
     * @return array<int, array<int, array{user_id:int,name:string,created_at:?string}>>
     */
    private function creatorsGrouped($rowIds, bool $tiktok = false): array
    {
        $ids = collect($rowIds)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        if ($tiktok && ! \Illuminate\Support\Facades\Schema::hasTable('video_ads_master_tiktok_creators')) {
            return []; // run php artisan migrate
        }
        $model = $tiktok ? VideoAdsMasterTiktokCreator::class : VideoAdsMasterCreator::class;
        $assignments = $model::query()
            ->whereIn('video_ads_master_id', $ids)
            ->orderBy('id')
            ->get();

        $names = User::withTrashed()
            ->whereIn('id', $assignments->pluck('user_id')->unique()->filter())
            ->pluck('name', 'id');

        $grouped = [];
        foreach ($assignments as $assignment) {
            $rowId = (int) $assignment->video_ads_master_id;
            $grouped[$rowId][] = [
                'user_id'    => (int) $assignment->user_id,
                'name'       => $names[$assignment->user_id] ?? 'Unknown',
                'created_at' => $this->formatCreatorCreatedAt($assignment->created_at),
            ];
        }

        return $grouped;
    }

    private function formatCreatorCreatedAt($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Carbon::parse($value, self::CREATOR_TZ)->format('M j, Y g:i A');
    }

    /**
     * Dropdown choices for Creator: Mariya and Rahul, matched from the user table.
     */
    private function creatorUserOptions(): array
    {
        $users = User::query()
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->whereNotNull('name')
            ->where('name', '!=', '')
            ->orderBy('id')
            ->get(['id', 'name']);

        $options = [];
        foreach (self::CREATOR_DROPDOWN_NAMES as $label) {
            $match = $users->first(fn ($user) => strcasecmp(trim($user->name), $label) === 0)
                ?: $users->first(fn ($user) => stripos(trim($user->name), $label) === 0);
            if (!$match || isset($options[$match->id])) {
                continue;
            }
            $options[$match->id] = [
                'id'   => (int) $match->id,
                'name' => $label,
            ];
        }

        return array_values($options);
    }

    /**
     * Full user-table list for the + button, so extra names can be added.
     */
    private function allCreatorUserOptions(): array
    {
        return User::query()
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->whereNotNull('name')
            ->where('name', '!=', '')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($user) => [
                'id'   => (int) $user->id,
                'name' => $user->name,
            ])
            ->values()
            ->all();
    }
}
