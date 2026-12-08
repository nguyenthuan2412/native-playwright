<?php
namespace NativePlaywright;

final class FileChooser
{
    public function __construct(private Page $page, private int $backendNodeId, private bool $multiple, private ?Frame $frame = null)
    {
    }

    public function page(): Page
    {
        return $this->page;
    }

    public function isMultiple(): bool
    {
        return $this->multiple;
    }

    /** @param string|array $files path(s) or ['name'=>, 'mimeType'=>, 'buffer'=>] payload(s) */
    public function setFiles(string|array $files): void
    {
        $params = ['files' => Locator::materializeFiles($files), 'backendNodeId' => $this->backendNodeId];
        $this->frame !== null ? $this->frame->send('DOM.setFileInputFiles', $params) : $this->page->send('DOM.setFileInputFiles', $params);
    }
}
