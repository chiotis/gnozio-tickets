<?php

declare(strict_types=1);

namespace App\Services\Forms;

use App\Services\Content\Yaml;
use App\Services\Content\YamlException;
use DateTimeImmutable;
use DateTimeZone;

/**
 * A parsed and checked booking form (docs/BOOKING_FORM.md). Immutable; build it with
 * fromYaml() or fromArray(), which throw FormException listing every problem found.
 */
final class FormDefinition
{
    public const FIELD_TYPES = ['text', 'textarea', 'email', 'phone', 'date', 'number', 'select', 'radio',
        'checkbox', 'yes_no', 'country', 'id_document', 'info', 'terms'];
    public const SPECIAL_TYPES = ['package_select', 'ticket_select', 'occupancy_select', 'option_select', 'addon', 'attendees',
        'discount_code', 'payment_option', 'summary'];
    /** Types that hold no answer. */
    public const DISPLAY_TYPES = ['info', 'summary'];

    /** @var array<string,array> every block and field by id, with '_scope' (top|attendee|option) */
    private array $fields = [];
    /** @var array<string,array> packages by id, tiers resolved */
    private array $packages = [];
    /** @var array<string,array> ticket types (options of the ticket_select block) by id */
    private array $ticketTypes = [];

    private function __construct(public readonly array $data, public readonly string $hash)
    {
    }

    public static function fromYaml(string $yaml): self
    {
        try {
            $data = Yaml::parse($yaml);
        } catch (YamlException $e) {
            throw new FormException(['YAML: ' . $e->getMessage()]);
        }
        return self::fromArray(is_array($data) ? $data : [], hash('sha256', $yaml));
    }

    public static function fromArray(array $data, ?string $hash = null): self
    {
        $data += ['version' => 1, 'currency' => 'EUR', 'timezone' => 'Europe/Athens', 'settings' => [], 'quotas' => [], 'steps' => []];
        $data['settings'] = (is_array($data['settings']) ? $data['settings'] : []) + ['autosave_draft' => true, 'hold_minutes' => 30, 'max_persons' => null];
        $form = new self($data, $hash ?? hash('sha256', json_encode($data) ?: ''));
        $errors = FormSchema::check($form);
        if ($errors !== []) {
            throw new FormException($errors);
        }
        return $form;
    }

    /** @internal used by FormSchema while indexing */
    public function index(array &$errors): void
    {
        $this->fields = [];
        $this->packages = [];
        $this->ticketTypes = [];
        foreach ($this->steps() as $s => $step) {
            foreach ($step['blocks'] as $b => $block) {
                $this->add($block, 'top', "steps[{$s}].blocks[{$b}]", $errors, $step['id']);
                foreach ((array) ($block['options'] ?? []) as $o => $option) {
                    foreach (is_array($option) ? (array) ($option['fields'] ?? []) : [] as $f => $field) {
                        $field['_option'] = [$block['id'] ?? '', $option['id'] ?? ''];
                        $this->add($field, 'option', "steps[{$s}].blocks[{$b}].options[{$o}].fields[{$f}]", $errors, $step['id']);
                    }
                }
                if (($block['type'] ?? '') === 'attendees') {
                    foreach ((array) ($block['fields'] ?? []) as $f => $field) {
                        $this->add($field, 'attendee', "steps[{$s}].blocks[{$b}].fields[{$f}]", $errors, $step['id']);
                    }
                }
                if (($block['type'] ?? '') === 'package_select') {
                    foreach ((array) ($block['options'] ?? []) as $option) {
                        if (is_array($option) && isset($option['id'])) {
                            $this->packages[(string) $option['id']] = $option;
                        }
                    }
                }
                if (($block['type'] ?? '') === 'ticket_select') {
                    foreach ((array) ($block['options'] ?? []) as $option) {
                        if (is_array($option) && isset($option['id'])) {
                            $this->ticketTypes[(string) $option['id']] = $option;
                        }
                    }
                }
            }
        }
        foreach ($this->packages as $id => $p) {
            if (isset($p['tiers_from']) && !isset($p['tiers'])) {
                $this->packages[$id]['tiers'] = $this->packages[$p['tiers_from']]['tiers'] ?? [];
            }
        }
    }

    private function add(mixed $block, string $scope, string $path, array &$errors, string $stepId): void
    {
        if (!is_array($block) || !isset($block['id']) || !is_string($block['id']) || $block['id'] === '') {
            $errors[] = "{$path}.id: every block needs an id";
            return;
        }
        $id = $block['id'];
        if ($scope !== 'attendee' && isset($this->fields[$id]) && $this->fields[$id]['_scope'] !== 'attendee') {
            $errors[] = "{$path}.id: '{$id}' is used twice";
        }
        $block['_scope'] = $scope;
        $block['_path'] = $path;
        $block['_step'] = $stepId;
        if ($scope === 'attendee') {
            $this->fields['self.' . $id] = $block;
            return;
        }
        $this->fields[$id] = $block;
    }

    // ---------------------------------------------------------------- reading

    public function currency(): string
    {
        return (string) $this->data['currency'];
    }

    public function timezone(): DateTimeZone
    {
        return new DateTimeZone((string) $this->data['timezone']);
    }

    public function setting(string $key): mixed
    {
        return $this->data['settings'][$key] ?? null;
    }

    /** @return list<array> */
    public function steps(): array
    {
        $steps = [];
        foreach ((array) $this->data['steps'] as $step) {
            if (is_array($step)) {
                $step['blocks'] = is_array($step['blocks'] ?? null) ? array_values($step['blocks']) : [];
                $steps[] = $step + ['id' => '', 'title' => ''];
            }
        }
        return $steps;
    }

    /** Every block and nested field by id; attendee fields as "self.<id>". */
    public function fields(): array
    {
        return $this->fields;
    }

    public function field(string $id): ?array
    {
        return $this->fields[$id] ?? null;
    }

    /** First block of a type, or null. */
    public function blockOfType(string $type): ?array
    {
        foreach ($this->fields as $f) {
            if ($f['_scope'] === 'top' && ($f['type'] ?? '') === $type) {
                return $f;
            }
        }
        return null;
    }

    /** @return list<array> */
    public function blocksOfType(string $type): array
    {
        return array_values(array_filter($this->fields, static fn ($f) => $f['_scope'] === 'top' && ($f['type'] ?? '') === $type));
    }

    /** Title of the step that holds the package (or ticket) choice, as written in the form; null if none. */
    public function packageStepTitle(): mixed
    {
        foreach ($this->steps() as $step) {
            foreach ($step['blocks'] as $block) {
                if (in_array($block['type'] ?? '', ['package_select', 'ticket_select'], true)) {
                    return ($step['title'] ?? '') !== '' ? $step['title'] : null;
                }
            }
        }
        return null;
    }

    public function packages(): array
    {
        return $this->packages;
    }

    public function package(?string $id): ?array
    {
        return $id === null ? null : ($this->packages[$id] ?? null);
    }

    public function quotas(): array
    {
        $quotas = is_array($this->data['quotas']) ? $this->data['quotas'] : [];
        if ($this->setting('max_persons') !== null) {
            $quotas['_persons'] = (int) $this->setting('max_persons');
        }
        foreach ($this->ticketTypes as $id => $type) {
            if (isset($type['quantity']) && is_int($type['quantity'])) {
                $quotas[self::ticketQuota((string) $id)] = $type['quantity'];
            }
        }
        return $quotas;
    }

    /** The quota key a ticket type's "quantity" creates. */
    public static function ticketQuota(string $typeId): string
    {
        return '_ticket_' . $typeId;
    }

    // ---------------------------------------------------------------- tickets (docs/TICKETS_QR.md §1)

    /** The ticket_select block, or null for a registration form. */
    public function ticketBlock(): ?array
    {
        return $this->blockOfType('ticket_select');
    }

    /** @return array<string,array> ticket types by id */
    public function ticketTypes(): array
    {
        return $this->ticketTypes;
    }

    public function ticketType(?string $id): ?array
    {
        return $id === null ? null : ($this->ticketTypes[$id] ?? null);
    }

    /** Is a ticket type on sale at $at (its window, and a price still running)? */
    public function ticketAvailable(string $id, DateTimeImmutable $at): bool
    {
        $t = $this->ticketType($id);
        return $t !== null && $this->inWindow($t, $at) && $this->tierOf($t, $at) !== null;
    }

    /** Ticket quantities chosen, [type id => quantity > 0], in the order of the form. */
    public function ticketQuantities(array $answers): array
    {
        $block = $this->ticketBlock();
        $chosen = $block !== null && is_array($answers[$block['id']] ?? null) ? $answers[$block['id']] : [];
        $out = [];
        foreach ($this->ticketTypes as $id => $type) {
            $qty = $chosen[$id] ?? 0;
            if (is_numeric($qty) && (int) $qty > 0) {
                $out[(string) $id] = (int) $qty;
            }
        }
        return $out;
    }

    /**
     * Does a confirmed booking of this form get QR tickets? Always for a ticket form; for a
     * registration form when settings.issue_tickets is true (one ticket per attendee).
     */
    public function issuesTickets(): bool
    {
        return $this->ticketBlock() !== null || $this->setting('issue_tickets') === true;
    }

    // ---------------------------------------------------------------- dates and tiers

    /** A form date ("2027-02-14" or "2027-02-14T23:59:59") in the form's timezone. */
    public function date(string $value, bool $endOfDay = false): DateTimeImmutable
    {
        $d = new DateTimeImmutable($value, $this->timezone());
        if ($endOfDay && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            $d = $d->setTime(23, 59, 59);
        }
        return $d;
    }

    /** Is the package on sale at $at (its window, and a tier still running)? */
    public function packageAvailable(string $id, DateTimeImmutable $at): bool
    {
        $p = $this->package($id);
        if ($p === null) {
            return false;
        }
        return $this->inWindow($p, $at) && $this->tier($id, $at) !== null;
    }

    /** Is $at inside an item's available_from / available_until window? */
    public function inWindow(array $item, DateTimeImmutable $at): bool
    {
        if (!empty($item['available_from']) && $at < $this->date((string) $item['available_from'])) {
            return false;
        }
        return empty($item['available_until']) || $at <= $this->date((string) $item['available_until'], true);
    }

    /** Packages on sale at $at, "sort: top" ones first. */
    public function availablePackages(DateTimeImmutable $at): array
    {
        $out = array_filter($this->packages, fn ($p, $id) => $this->packageAvailable((string) $id, $at), ARRAY_FILTER_USE_BOTH);
        uasort($out, static fn ($a, $b) => (($b['sort'] ?? '') === 'top') <=> (($a['sort'] ?? '') === 'top'));
        return $out;
    }

    /**
     * The price tier in force at $at: the first whose 'until' (inclusive, end of day) has not
     * passed. Returns ['price', 'label', 'until', 'next' => next tier or null], or null when
     * the last tier has ended.
     */
    public function tier(string $packageId, DateTimeImmutable $at): ?array
    {
        $p = $this->package($packageId);
        return $p === null ? null : $this->tierOf($p, $at);
    }

    /** tier() for any priced item with "tiers" (or a single "price", which never ends). */
    public function tierOf(array $item, DateTimeImmutable $at): ?array
    {
        if (!isset($item['tiers']) && isset($item['price'])) {
            return ['price' => (int) $item['price'], 'label' => null, 'until' => null, 'next' => null];
        }
        $tiers = array_values((array) ($item['tiers'] ?? []));
        foreach ($tiers as $i => $tier) {
            if (empty($tier['until']) || $at <= $this->date((string) $tier['until'], true)) {
                return [
                    'price' => (int) $tier['price'],
                    'label' => $tier['label'] ?? null,
                    'until' => $tier['until'] ?? null,
                    'next' => isset($tiers[$i + 1]) ? ['price' => (int) $tiers[$i + 1]['price'], 'label' => $tiers[$i + 1]['label'] ?? null] : null,
                ];
            }
        }
        return null;
    }

    // ---------------------------------------------------------------- answers

    /**
     * How many attendees the answers describe: from the first count_from source that is
     * visible and answered (an occupancy option's persons, or a number field), else min (1).
     */
    public function persons(array $answers): int
    {
        $block = $this->blockOfType('attendees');
        if ($block === null) {
            return 1;
        }
        foreach ((array) ($block['count_from'] ?? []) as $source) {
            $f = $this->field((string) $source);
            if ($f === null || !$this->isVisible((string) $source, $answers)) {
                continue;
            }
            $value = $answers[$source] ?? null;
            if (($f['type'] ?? '') === 'ticket_select') {
                $total = array_sum($this->ticketQuantities($answers));
                if ($total >= 1) {
                    return min($total, 50);
                }
                continue;
            }
            if (($f['type'] ?? '') === 'occupancy_select') {
                foreach ((array) $f['options'] as $o) {
                    if ((string) $o['id'] === (string) $value) {
                        return max(1, (int) ($o['persons'] ?? 1));
                    }
                }
            } elseif (is_numeric($value) && (int) $value >= 1) {
                return min((int) $value, (int) ($f['validation']['max'] ?? 50));
            }
        }
        return max(1, (int) ($block['min'] ?? 1));
    }

    /** Is a top-level field shown, given the answers (its step, itself, its parent option)? */
    public function isVisible(string $id, array $answers): bool
    {
        $f = $this->field($id);
        if ($f === null) {
            return false;
        }
        foreach ($this->steps() as $step) {
            if ($step['id'] === $f['_step'] && !Conditions::evaluate($step['visible_if'] ?? null, $answers)) {
                return false;
            }
        }
        if (isset($f['_option'])) {
            [$parent, $option] = $f['_option'];
            if (!$this->isVisible($parent, $answers) || Conditions::norm($answers[$parent] ?? null) !== (string) $option) {
                return false;
            }
        }
        return Conditions::evaluate($f['visible_if'] ?? null, $answers);
    }

    /** Is an attendee-card field (or per-person add-on) shown for this attendee? */
    public function isVisibleFor(array $f, array $answers, array $attendee): bool
    {
        if ($f['_scope'] === 'top' && !$this->isVisible($f['id'], $answers)) {
            return false;
        }
        return Conditions::evaluate($f['visible_if'] ?? null, $answers, $attendee);
    }

    /** Options of a select/radio/option list as [id => label]. */
    public static function options(array $field): array
    {
        $out = [];
        foreach ((array) ($field['options'] ?? []) as $o) {
            if (is_array($o)) {
                $out[(string) ($o['id'] ?? '')] = $o['label'] ?? (string) ($o['id'] ?? '');
            } else {
                $out[(string) $o] = (string) $o;
            }
        }
        return $out;
    }
}
