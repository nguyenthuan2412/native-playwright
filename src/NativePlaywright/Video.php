<?php
namespace NativePlaywright;

/**
 * Video of a page (context option recordVideo => ['dir' => ..., 'size' => ['width','height']]).
 * Frames come from the page screencast and are encoded to WebM (VP8) by ffmpeg, which must be installed
 * (apt-get install ffmpeg / brew install ffmpeg) or given with NATIVE_PLAYWRIGHT_FFMPEG.
 * The file is complete once the page is closed.
 */
final class Video
{
    private const FPS = 25;
    private static ?string $ffmpeg = null;

    /** @var resource|null */
    private $proc = null;
    /** @var resource|null */
    private $stdin = null;
    private ?string $lastFrame = null;
    private float $lastTs = 0.0;
    private bool $finished = false;
    private int $consumer = 0;

    public function __construct(private Page $page, private string $path, int $width, int $height)
    {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        $w = $width - $width % 2;
        $h = $height - $height % 2;
        $cmd = [self::ffmpeg(), '-loglevel', 'error', '-f', 'image2pipe', '-avioflags', 'direct', '-fpsprobesize', '0', '-probesize', '32',
            '-analyzeduration', '0', '-c:v', 'mjpeg', '-i', 'pipe:0', '-y', '-an', '-r', (string)self::FPS, '-c:v', 'vp8', '-qmin', '0',
            '-qmax', '50', '-crf', '8', '-deadline', 'realtime', '-speed', '8', '-b:v', '1M', '-threads', '1',
            '-vf', "pad=$w:$h:0:0:gray,crop=$w:$h:0:0", $path];
        $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        if (!is_resource($proc)) {
            throw new Exception('Cannot start ffmpeg for video recording');
        }
        $this->proc = $proc;
        $this->stdin = $pipes[0];
        $self = $this;
        $this->consumer = $page->addScreencastConsumer(static function (string $jpeg, float $ts) use ($self): void {
            $self->onFrame($jpeg, $ts);
        }, ['maxWidth' => $w, 'maxHeight' => $h]);
    }

    /** Path to a working ffmpeg, or an Exception explaining how to get one. */
    public static function ffmpeg(): string
    {
        if (self::$ffmpeg !== null) {
            return self::$ffmpeg;
        }
        $env = getenv('NATIVE_PLAYWRIGHT_FFMPEG');
        $candidates = is_string($env) && $env !== '' ? [$env] : array_filter([trim((string)shell_exec('command -v ffmpeg 2>/dev/null')), '/usr/bin/ffmpeg', '/usr/local/bin/ffmpeg', '/opt/homebrew/bin/ffmpeg']);
        foreach (array_unique($candidates) as $c) {
            if (!is_file($c) || !is_executable($c)) {
                continue;
            }
            // run directly (no shell) so a broken binary can't print to our terminal
            $p = @proc_open([$c, '-hide_banner', '-encoders'], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
            if (!is_resource($p)) {
                continue;
            }
            $out = (string)stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            if (proc_close($p) === 0 && str_contains($out, 'vp8')) {
                return self::$ffmpeg = $c;
            }
        }
        throw new Exception('recordVideo needs a working ffmpeg with VP8 (apt-get install ffmpeg / brew install ffmpeg), or set NATIVE_PLAYWRIGHT_FFMPEG');
    }

    /** @internal */
    public function onFrame(string $jpeg, float $ts): void
    {
        if ($this->finished) {
            return;
        }
        if ($this->lastFrame !== null) {
            // hold the previous frame for as long as it was on screen
            $repeat = max(1, (int)round(($ts - $this->lastTs) * self::FPS));
            for ($i = 0; $i < $repeat; $i++) {
                $this->write($this->lastFrame);
            }
        }
        $this->lastFrame = $jpeg;
        $this->lastTs = $ts;
    }

    private function write(string $data): void
    {
        if ($this->stdin === null) {
            return;
        }
        while ($data !== '') {
            $n = @fwrite($this->stdin, $data);
            if ($n === false || $n === 0) {
                return;
            }
            $data = substr($data, $n);
        }
    }

    /** @internal called when the page closes */
    public function finish(): void
    {
        if ($this->finished) {
            return;
        }
        $this->finished = true;
        $this->page->removeScreencastConsumer($this->consumer);
        if ($this->lastFrame !== null) {
            $repeat = max(1, (int)round((microtime(true) - $this->lastTs) * self::FPS));
            for ($i = 0; $i < min($repeat, self::FPS * 5); $i++) {
                $this->write($this->lastFrame);
            }
        }
        if ($this->stdin !== null) {
            fclose($this->stdin);
            $this->stdin = null;
        }
        if ($this->proc !== null) {
            proc_close($this->proc);
            $this->proc = null;
        }
    }

    /** Where the video is (or will be) written. */
    public function path(): string
    {
        return $this->path;
    }

    /** Copy the video once the page has been closed. */
    public function saveAs(string $path): void
    {
        if (!$this->finished) {
            throw new Exception('Page is not yet closed. Close the page prior to calling saveAs');
        }
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        if (!copy($this->path, $path)) {
            throw new Exception("Cannot save video to $path");
        }
    }

    public function delete(): void
    {
        if ($this->finished && is_file($this->path)) {
            unlink($this->path);
        }
    }
}
