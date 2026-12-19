<?php

declare(strict_types=1);

/*
 * Spanish messages for the validation rules this app uses. Rules missing here fall back to English.
 */
return [
    'array' => 'El campo :attribute debe ser una lista.',
    'before_or_equal' => 'El campo :attribute debe ser una fecha anterior o igual a :date.',
    'confirmed' => 'La confirmación de :attribute no coincide.',
    'current_password' => 'La contraseña es incorrecta.',
    'date' => 'El campo :attribute debe ser una fecha válida.',
    'date_format' => 'El campo :attribute debe tener el formato :format.',
    'decimal' => 'El campo :attribute debe tener :decimal decimales.',
    'email' => 'El campo :attribute debe ser un correo electrónico válido.',
    'enum' => 'El :attribute seleccionado no es válido.',
    'exists' => 'El :attribute seleccionado no es válido.',
    'gt' => [
        'numeric' => 'El campo :attribute debe ser mayor que :value.',
    ],
    'gte' => [
        'numeric' => 'El campo :attribute debe ser mayor o igual que :value.',
    ],
    'image' => 'El campo :attribute debe ser una imagen.',
    'in' => 'El :attribute seleccionado no es válido.',
    'integer' => 'El campo :attribute debe ser un número entero.',
    'lowercase' => 'El campo :attribute debe estar en minúsculas.',
    'max' => [
        'array' => 'El campo :attribute no debe tener más de :max elementos.',
        'file' => 'El campo :attribute no debe pesar más de :max kilobytes.',
        'numeric' => 'El campo :attribute no debe ser mayor que :max.',
        'string' => 'El campo :attribute no debe tener más de :max caracteres.',
    ],
    'mimes' => 'El campo :attribute debe ser un archivo de tipo: :values.',
    'min' => [
        'array' => 'El campo :attribute debe tener al menos :min elementos.',
        'file' => 'El campo :attribute debe pesar al menos :min kilobytes.',
        'numeric' => 'El campo :attribute debe ser al menos :min.',
        'string' => 'El campo :attribute debe tener al menos :min caracteres.',
    ],
    'missing' => 'El campo :attribute no debe estar presente.',
    'numeric' => 'El campo :attribute debe ser un número.',
    'password' => [
        'letters' => 'El campo :attribute debe contener al menos una letra.',
        'mixed' => 'El campo :attribute debe contener al menos una mayúscula y una minúscula.',
        'numbers' => 'El campo :attribute debe contener al menos un número.',
        'symbols' => 'El campo :attribute debe contener al menos un símbolo.',
        'uncompromised' => 'El :attribute indicado apareció en una filtración de datos. Elige otro.',
    ],
    'present' => 'El campo :attribute debe estar presente.',
    'prohibited' => 'El campo :attribute no está permitido.',
    'prohibited_if' => 'El campo :attribute no está permitido cuando :other es :value.',
    'required' => 'El campo :attribute es obligatorio.',
    'required_if' => 'El campo :attribute es obligatorio cuando :other es :value.',
    'string' => 'El campo :attribute debe ser texto.',
    'unique' => 'El :attribute ya está en uso.',
    'uuid' => 'El campo :attribute debe ser un UUID válido.',

    'custom' => [
        'spent_on' => [
            'before_or_equal' => 'La fecha no puede ser futura.',
        ],
    ],

    'attributes' => [
        'amount' => 'monto',
        'category_id' => 'categoría',
        'client_uuid' => 'identificador',
        'currency' => 'moneda',
        'current_password' => 'contraseña actual',
        'email' => 'correo electrónico',
        'exchange_rate' => 'tasa',
        'items' => 'artículos',
        'items.*.description' => 'descripción',
        'items.*.discount' => 'descuento',
        'items.*.line_total' => 'total de línea',
        'items.*.quantity' => 'cantidad',
        'items.*.unit_price' => 'precio unitario',
        'month' => 'mes',
        'name' => 'nombre',
        'notes' => 'nota',
        'password' => 'contraseña',
        'payment_method' => 'método de pago',
        'rate_mode' => 'modo de tasa',
        'receipt_image' => 'imagen de la factura',
        'receipt_items' => 'artículos',
        'receipt_items.*.description' => 'descripción',
        'receipt_items.*.discount' => 'descuento',
        'receipt_items.*.line_total' => 'total de línea',
        'receipt_items.*.quantity' => 'cantidad',
        'receipt_items.*.unit_price' => 'precio unitario',
        'spent_on' => 'fecha',
    ],
];
