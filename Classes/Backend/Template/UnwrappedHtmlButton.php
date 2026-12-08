<?php

declare(strict_types=1);

namespace Causal\Cloudflare\Backend\Template;

use TYPO3\CMS\Backend\Template\Components\Buttons\FullyRenderedButton;

/**
 * Docheader "button" rendering its HTML source as-is, without the
 * "btn btn-default" frame added by the core, so that form controls look native.
 */
class UnwrappedHtmlButton extends FullyRenderedButton
{
    public function isValid(): bool
    {
        // The core only accepts the exact FullyRenderedButton class
        return trim($this->getHtmlSource()) !== '';
    }

    public function render(): string
    {
        return '<span class="me-2">' . $this->getHtmlSource() . '</span>';
    }

    public function __toString(): string
    {
        return $this->render();
    }
}
