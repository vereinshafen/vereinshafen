<?php

namespace Vereinshafen\Core\Listing;

use Closure;
use Symfony\Component\Form\FormTypeInterface;

/** The one bulk action of a list. */
final readonly class BulkAction
{
    /**
     * @param string                                    $labelKey    button text and bar title, in the list's domain
     * @param string                                    $right       attribute for is_granted without subject; checkboxes, bar and POST only with it
     * @param class-string<FormTypeInterface<mixed>>    $formType    the fields of the bar; rendered as the named form "bulk"
     * @param Closure(ListSelection, mixed): BulkResult $handler     gets the selection and the form's data
     * @param string                                    $changedKey  flash "success", parameter %count%
     * @param string                                    $leftOutKey  flash "warning", parameters %count% and %reasons%
     * @param array<string, mixed>                      $formOptions
     */
    public function __construct(
        public string $labelKey,
        public string $right,
        public string $formType,
        public Closure $handler,
        public string $changedKey,
        public string $leftOutKey,
        public array $formOptions = [],
    ) {
    }
}
