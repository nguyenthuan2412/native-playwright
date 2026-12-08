<?php
namespace NativePlaywright;

/** expect(Response|APIResponse) matchers. */
final class APIResponseAssertions extends Assertions
{
    protected function subject(): string
    {
        return 'response';
    }

    /** Status code is 2xx. */
    public function toBeOK(): void
    {
        $r = $this->actual;
        $status = $r->status();
        $this->assertOnce('toBeOK', null, $status >= 200 && $status <= 299, $status . ' ' . $r->statusText() . ' ' . $r->url());
    }
}
