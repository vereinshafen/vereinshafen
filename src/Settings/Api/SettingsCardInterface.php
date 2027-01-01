<?php

namespace Vereinshafen\Settings\Api;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Contracts\Translation\TranslatableInterface;

/** A card of the settings page: the core shows its form, checks the input and has it saved. */
#[AutoconfigureTag]
interface SettingsCardInterface
{
    /** The subject in the core, such as "mail", the id in a module. */
    public function name(): string;

    public function title(): TranslatableInterface;

    /** @return class-string<FormTypeInterface<mixed>> a form without a button; the core adds it */
    public function formType(): string;

    /** @return array<string, mixed>|object the stored values as the form edits them */
    public function load(): array|object;

    /** @param array<string, mixed>|object $data what load() returned, with the valid input */
    public function save(array|object $data): void;
}
