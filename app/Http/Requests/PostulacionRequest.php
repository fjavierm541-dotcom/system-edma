<?php

namespace App\Http\Requests;

use App\Models\PostulacionLaboral;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

class PostulacionRequest extends FormRequest
{
    private string $telefonoInternacional;

    public function telefonoInternacional(): string
    {
        return $this->telefonoInternacional;
    }

    protected function prepareForValidation(): void
    {
        $numero = $this->input('numero_documento');
        if (is_string($numero)) {
            $this->merge(['numero_documento' => PostulacionLaboral::normalizarDocumento($numero)]);
        }
    }

    public function rules(): array
    {
        return [
            'nombres' => ['required', 'string', 'max:100', 'regex:/\pL/u'],
            'apellidos' => ['required', 'string', 'max:100', 'regex:/\pL/u'],
            'pais_nacionalidad_id' => ['bail', 'required', 'integer', Rule::exists('paises', 'id')->where('activo', true)],
            'tipo_documento' => ['required', 'string', 'in:dni,pasaporte'],
            'numero_documento' => ['required', 'string', 'max:50', 'regex:~^[\pL\pN][\pL\pN./-]*$~u'],
            'correo_electronico' => ['required', 'string', 'email', 'max:150'],
            'telefono_region' => ['sometimes', 'required', 'string', Rule::in(PhoneNumberUtil::getInstance()->getSupportedRegions())],
            'telefono' => ['bail', 'required', 'string', 'max:30', 'regex:/^\+?[0-9\s().-]+$/D',
                function ($attribute, $value, $fail) {
                    $region = $this->input('telefono_region');
                    $util = PhoneNumberUtil::getInstance();
                    $error = 'Revisa el número y el país del teléfono.';
                    if ($region !== null && !in_array($region, $util->getSupportedRegions(), true)) {
                        return $fail($error);
                    }
                    try {
                        // Los envíos anteriores a la incorporación del selector incluyen el prefijo completo.
                        $numero = $util->parse($value, $region);
                    } catch (NumberParseException) {
                        return $fail($error);
                    }
                    $valido = $region ? $util->isValidNumberForRegion($numero, $region) : $util->isValidNumber($numero);
                    $e164 = $util->format($numero, PhoneNumberFormat::E164);
                    if (!$valido || !preg_match('/^\+[1-9]\d{1,14}$/D', $e164)) {
                        return $fail($error);
                    }
                    $this->telefonoInternacional = $e164;
                },
            ],
            'area_interes' => ['nullable', 'string', 'max:150'],
            'consentimiento_aceptado' => ['accepted'],
            'cv' => ['bail', 'required', 'file', 'max:5120', 'mimetypes:application/pdf',
                function ($attribute, UploadedFile $file, $fail) {
                    if (strtolower($file->getClientOriginalExtension()) !== 'pdf') {
                        $fail('Selecciona un archivo con extensión .pdf.');
                    } elseif (mb_strlen($file->getClientOriginalName()) > 255
                        || preg_match('/[\x00-\x1f\x7f]/', $file->getClientOriginalName())) {
                        $fail('Cambia el nombre del archivo por uno de hasta 255 caracteres.');
                    } elseif (!$this->estructuraPdfValida($file->get())) {
                        $fail('El PDF parece dañado o incompleto. Vuelve a exportarlo y selecciónalo de nuevo.');
                    }
                },
            ],
        ];
    }

    private function estructuraPdfValida(string $pdf): bool
    {
        // Comprueba cabecera, objetos y posición de la última tabla o flujo de referencias.
        if (!preg_match('/\A%PDF-(?:1\.[0-7]|2\.0)\s/', $pdf)
            || !preg_match('/\d+\s+\d+\s+obj\b/', $pdf)
            || !str_contains($pdf, 'endobj')
            || !preg_match('/startxref\s+(\d+)\s+%%EOF\s*\z/', $pdf, $match)) {
            return false;
        }

        $offset = (int) $match[1];
        if ($offset < 8 || $offset >= strlen($pdf)) {
            return false;
        }

        // Los comentarios son separadores válidos entre tokens PDF. Mantener intactos
        // los bytes originales hasta resolver startxref, incluidos los flujos binarios.
        $xref = ltrim(substr($pdf, $offset), "\x00\t\n\f\r ");
        if (str_starts_with($xref, 'xref')) {
            if (!preg_match('/^xref\s+\d+\s+\d+\s+\d{10}\s+\d{5}\s+[nf]/', $xref)
                || !str_contains($xref, 'trailer')) {
                return false;
            }
            // Un PDF linealizado puede tener la raíz en el primer tráiler.
            $separador = '(?:[\s\x00]++|%[^\r\n]*+[\r\n])++';
            return (bool) preg_match('~/Root'.$separador.'\d+'.$separador.'\d+'.$separador.'R\b~', $pdf);
        }

        $inicioFlujo = strpos($xref, 'stream');
        if ($inicioFlujo === false || !str_contains($xref, 'endstream')) {
            return false;
        }
        $diccionario = preg_replace('/%[^\r\n]*/', ' ', substr($xref, 0, $inicioFlujo));
        return preg_match('~^\d+\s+\d+\s+obj\s*<<~', $diccionario)
            && preg_match('~/Type\s*/XRef\b~', $diccionario);
    }

    public function messages(): array
    {
        return [
            'required' => 'Completa este campo.',
            'string' => 'Ingresa un texto válido.',
            'max' => 'Usa hasta :max caracteres.',
            'regex' => 'Revisa el formato de este campo.',
            'pais_nacionalidad_id.*' => 'Selecciona un país de la lista.',
            'tipo_documento.*' => 'Selecciona DNI o pasaporte.',
            'correo_electronico.email' => 'Ingresa un correo electrónico válido.',
            'telefono.regex' => 'Usa dígitos, espacios, paréntesis o guiones.',
            'telefono_region.*' => 'Selecciona el país de tu teléfono.',
            'consentimiento_aceptado.accepted' => 'Acepta el tratamiento de datos para enviar tu perfil.',
            'cv.max' => 'El PDF no puede superar los 5 MiB.',
            'cv.required' => 'Selecciona tu currículum para continuar.',
            'cv.file' => 'Selecciona un archivo PDF.',
            'cv.mimetypes' => 'El contenido del archivo no corresponde a un PDF.',
            'cv.uploaded' => match ($this->file('cv') instanceof UploadedFile ? $this->file('cv')->getError() : null) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'El archivo supera el límite de carga. Selecciona un PDF de hasta 5 MiB.',
                UPLOAD_ERR_PARTIAL => 'El PDF llegó incompleto. Vuelve a seleccionarlo.',
                UPLOAD_ERR_NO_FILE => 'Selecciona tu currículum para continuar.',
                default => 'No se pudo cargar el archivo. Vuelve a intentarlo en unos minutos.',
            },
        ];
    }
}
