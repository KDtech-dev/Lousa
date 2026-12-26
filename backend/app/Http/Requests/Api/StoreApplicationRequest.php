<?php

namespace App\Http\Requests\Api;

use App\Enums\AttemptMode;
use App\Models\AssessmentApplication;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreApplicationRequest extends FormRequest
{
    // An explicit offset is required; a bare local time would silently be read as UTC.
    private const DATE_RULE = 'date_format:Y-m-d\TH:i:sp,Y-m-d\TH:i:sP,Y-m-d\TH:i:s.vp,Y-m-d\TH:i:s.vP';

    public function authorize(): Response
    {
        return Gate::inspect('manage', AssessmentApplication::class);
    }

    public function rules(): array
    {
        return [
            'assessmentId' => ['required', 'string', 'regex:/^\d{1,18}$/'],
            'accessMode' => ['sometimes', 'required', 'in:name'],
            'allowedEmails' => ['sometimes', 'array', 'max:0'],
            'appRequired' => ['sometimes', 'declined'],
            'startAt' => ['bail', 'required', 'string', self::DATE_RULE],
            'endAt' => ['bail', 'required', 'string', self::DATE_RULE],
            'durationMinutes' => ['bail', 'required', 'integer', 'between:1,1440'],
            'attemptMode' => ['sometimes', 'required', Rule::enum(AttemptMode::class)],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['startAt', 'endAt'])) {
                return;
            }

            if ($this->endsAt()->lessThanOrEqualTo($this->startsAt())) {
                $validator->errors()->add('endAt', 'O encerramento deve ocorrer depois do início.');
            } elseif ($this->endsAt()->lessThanOrEqualTo(now())) {
                $validator->errors()->add('endAt', 'O encerramento deve estar no futuro.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'assessmentId.*' => 'Selecione uma avaliação.',
            'accessMode.*' => 'Por enquanto, o acesso é somente pelo nome informado.',
            'allowedEmails.*' => 'A lista de e-mails autorizados ainda não está disponível.',
            'appRequired.*' => 'O aplicativo obrigatório ainda não está disponível.',
            'startAt.*' => 'Informe uma data e um horário de início válidos.',
            'endAt.*' => 'Informe uma data e um horário de encerramento válidos.',
            'durationMinutes.*' => 'Informe uma duração inteira entre 1 e 1.440 minutos.',
            'attemptMode.*' => 'Escolha uma ou várias tentativas.',
        ];
    }

    public function startsAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->input('startAt'))->utc()->startOfSecond();
    }

    public function endsAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->input('endAt'))->utc()->startOfSecond();
    }

    public function attemptMode(): AttemptMode
    {
        return AttemptMode::from($this->input('attemptMode', AttemptMode::Single->value));
    }
}
