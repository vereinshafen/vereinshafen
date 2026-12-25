<?php

namespace Vereinshafen\Core\Mail;

use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Module\ModuleSet;
use Vereinshafen\Core\Validation\InputRefusedException;
use Vereinshafen\Core\Validation\InputRules;

/** The templates of the core and of the running modules with the edited texts. */
#[Autoconfigure(public: true)]
final class MailTemplates
{
    private const string PLACEHOLDER = '/\{\{([a-z][a-z0-9_]*)\}\}/';

    public function __construct(
        private readonly ModuleSet $modules,
        private readonly EntityManagerInterface $entities,
        private readonly MailHtml $html,
        private readonly Actor $actor,
        private readonly InputRules $rules,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /**
     * The rules of the template form, by its field names; fresh instances per call.
     *
     * @return array<string, list<Constraint>>
     */
    public static function constraints(): array
    {
        return [
            'subject' => [new Assert\NotBlank(), new Assert\Length(max: 255)],
            'body' => [new Assert\NotBlank()],
        ];
    }

    /** @return list<MailTemplate> */
    public function all(): array
    {
        $templates = [];
        foreach ($this->definitions() as $domain => $definition) {
            $templates[] = $this->build($domain, $definition);
        }

        return $templates;
    }

    /** @throws MailTemplateNotFoundException */
    public function get(string $key): MailTemplate
    {
        foreach ($this->definitions() as $domain => $definition) {
            if ($definition->key === $key) {
                return $this->build($domain, $definition);
            }
        }

        throw new MailTemplateNotFoundException($key);
    }

    /** @throws MailTemplateNotFoundException|InputRefusedException|UnknownPlaceholderException */
    public function edit(string $key, string $subject, string $body): void
    {
        $this->actor->require('core.mail.manage');
        $template = $this->get($key);
        $rules = self::constraints();
        $this->rules->check(['subject' => [$subject, $rules['subject']], 'body' => [$body, $rules['body']]]);
        $body = $this->html->sanitize($body);
        $definition = $this->definition($key);
        $unknown = $definition->undeclaredIn($subject . "\n" . $body);
        // A single "{{" or "}}" is broken as well.
        array_push($unknown, ...array_intersect(MailHtml::placeholderProblems($body, $definition->placeholders), ['{{', '}}']));
        if ($unknown !== []) {
            throw new UnknownPlaceholderException($unknown);
        }

        $row = $this->entities->find(EditedMailTemplate::class, $key);
        if ($row === null) {
            $this->entities->persist(new EditedMailTemplate($key, $subject, $body));
        } else {
            $row->change($subject, $body);
        }
        $this->entities->flush();
    }

    /** Back to the text that came with the program or module. */
    public function reset(string $key): void
    {
        $this->actor->require('core.mail.manage');
        $row = $this->entities->find(EditedMailTemplate::class, $key);
        if ($row !== null) {
            $this->entities->remove($row);
            $this->entities->flush();
        }
    }

    /**
     * One pass, so a {{...}} inside a value stays as it is.
     *
     * @param array<string, string> $values one per declared placeholder
     *
     * @return array{string, string} subject, body as HTML
     */
    public function render(string $key, array $values): array
    {
        $template = $this->get($key);
        foreach ($template->placeholders as $name) {
            if (!isset($values[$name])) {
                throw new InvalidArgumentException(sprintf('The value of the placeholder "%s" is missing.', $name));
            }
        }
        $values = array_intersect_key($values, array_flip($template->placeholders));
        $replace = static fn(string $text): string => (string) preg_replace_callback(
            self::PLACEHOLDER,
            static fn(array $match): string => in_array($match[1], $template->placeholders, true) ? $values[$match[1]] : $match[0],
            $text
        );

        return [$replace($template->subject), $this->html->fill($template->body, $values)];
    }

    public function isConfidential(string $key): bool
    {
        return $this->definition($key)->confidential;
    }

    private function definition(string $key): MailTemplateDefinition
    {
        foreach ($this->definitions() as $definition) {
            if ($definition->key === $key) {
                return $definition;
            }
        }

        throw new MailTemplateNotFoundException($key);
    }

    /** @return iterable<string, MailTemplateDefinition> by the domain of the owner */
    private function definitions(): iterable
    {
        yield from self::coreDefinitions($this->projectDir);
        foreach ($this->modules->loaded() as $id => $manifest) {
            foreach ($manifest->mailTemplates() as $definition) {
                yield $id => $definition;
            }
        }
    }

    /** @return iterable<string, MailTemplateDefinition> */
    private static function coreDefinitions(string $projectDir): iterable
    {
        yield 'core' => new MailTemplateDefinition('core.test', 'mail.test', $projectDir . '/mail/test.subject.txt', $projectDir . '/mail/test.body.html', ['club_name']);
        yield 'core' => new MailTemplateDefinition('core.second_factor_added', 'mail.second_factor_added', $projectDir . '/mail/second_factor_added.subject.txt', $projectDir . '/mail/second_factor_added.body.html', ['name']);
        yield 'core' => new MailTemplateDefinition('core.second_factor_removed', 'mail.second_factor_removed', $projectDir . '/mail/second_factor_removed.subject.txt', $projectDir . '/mail/second_factor_removed.body.html', ['name']);
    }

    private function build(string $domain, MailTemplateDefinition $definition): MailTemplate
    {
        $row = $this->entities->find(EditedMailTemplate::class, $definition->key);
        if ($row !== null) {
            $this->entities->refresh($row);
        }
        $subject = $row?->getSubject() ?? $this->read($definition->subjectFile);
        $body = $row?->getBody() ?? ($definition->bodyIsHtml() ? $this->read($definition->bodyFile) : MailHtml::fromText($this->read($definition->bodyFile)));

        return new MailTemplate($definition->key, $domain, $definition->labelKey, $subject, $body, $definition->placeholders, $row !== null);
    }

    private function read(string $file): string
    {
        $text = @file_get_contents($file);
        if ($text === false) {
            throw new RuntimeException(sprintf('The mail text "%s" cannot be read.', $file));
        }

        return $text;
    }
}
