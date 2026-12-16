<?php

namespace ActiveLayer\Laravel\Rules;

use ActiveLayer\Laravel\ActiveLayer;
use ActiveLayer\Laravel\Verdict;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\ValidatorAwareRule;
use Illuminate\Validation\Validator;

/**
 * Fails validation when ActiveLayer marks the submission as spam.
 *
 * Attach it to any one attribute of the form. The attribute only decides
 * where the error shows.
 *
 * The rule reads the validator's raw data, not validated data: when it runs,
 * the attributes after it have not been checked yet. It skips the API call
 * when an earlier attribute already failed, but it cannot know that a later
 * one will. Put it on the last attribute, so a check is only spent on a
 * submission that passed every other rule.
 */
class NotSpam implements DataAwareRule, ValidationRule, ValidatorAwareRule
{
    /**
     * Run the rule even when the attribute it is attached to is empty.
     */
    public bool $implicit = true;

    /** @var array<array-key, mixed> */
    protected array $data = [];

    protected ?Validator $validator = null;

    protected ?Verdict $verdict = null;

    /**
     * @param  array<string, string|list<string>>|null  $fields  API field => input name(s). Null uses the config map.
     * @param  string|null  $type  form, comment, user_registration or review. Null uses the config default.
     * @param  array<string, mixed>  $context  Extra context entries, for example form_id or form_name.
     * @param  string|null  $message  A custom validation message.
     * @param  (Closure(): array<array-key, mixed>)|null  $input  Supplies the input instead of the validator data.
     */
    public function __construct(
        protected ?array $fields = null,
        protected ?string $type = null,
        protected array $context = [],
        protected ?string $message = null,
        protected ?Closure $input = null,
    ) {}

    /**
     * @param  array<array-key, mixed>  $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function setValidator(\Illuminate\Contracts\Validation\Validator $validator): static
    {
        $this->validator = $validator instanceof Validator ? $validator : null;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // A submission that already failed an earlier rule is rejected anyway,
        // so do not spend an API request on it. Rules on later attributes
        // have not run yet at this point.
        if ($this->validator?->errors()->isNotEmpty()) {
            return;
        }

        $input = $this->input !== null ? ($this->input)() : $this->data;

        $this->verdict = app(ActiveLayer::class)->checkInput($input, $this->fields, $this->type, $this->context);

        if ($this->verdict->isSpam()) {
            $this->message !== null
                ? $fail($this->message)
                : $fail('activelayer::validation.spam')->translate();
        }
    }

    /**
     * The verdict of the last run, or null when the rule did not run.
     */
    public function verdict(): ?Verdict
    {
        return $this->verdict;
    }
}
