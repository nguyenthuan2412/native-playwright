<?php
namespace NativePlaywright;

final class ConsoleMessage
{
    /** @var list<JSHandle>|null */
    private ?array $handles = null;

    /**
     * @param list<mixed> $values argument values (by value when JSON-serializable, else their description)
     * @param list<array> $remote CDP RemoteObjects of the arguments
     */
    public function __construct(private ?Page $page, private string $type, private string $text, private array $values, private array $location, private ?Frame $frame = null, private array $remote = [])
    {
    }

    /** log | debug | info | error | warning | dir | table | trace | clear | assert | ... */
    public function type(): string
    {
        return $this->type;
    }

    public function text(): string
    {
        return $this->text;
    }

    /**
     * The console call's arguments as handles (Playwright: msg.args()), e.g. $msg->args()[0]->jsonValue().
     * @return list<JSHandle>
     */
    public function args(): array
    {
        if ($this->handles === null) {
            $this->handles = [];
            foreach ($this->remote as $r) {
                $this->handles[] = $this->frame !== null ? $this->frame->wrapHandle($r) : throw new Exception('Console message has no owning frame');
            }
        }
        return $this->handles;
    }

    /** @internal argument values without a round trip (tracing) */
    public function values(): array
    {
        return $this->values;
    }

    /** ['url' => ..., 'lineNumber' => ..., 'columnNumber' => ...] */
    public function location(): array
    {
        return $this->location;
    }

    public function page(): ?Page
    {
        return $this->page;
    }

    public function __toString(): string
    {
        return $this->text;
    }
}
