<?php

return [
    'required' => 'O campo :attribute é obrigatório.', 'present' => 'O campo :attribute deve estar presente.',
    'string' => 'O campo :attribute deve ser um texto.', 'email' => 'Informe um e-mail válido.',
    'integer' => 'O campo :attribute deve ser um inteiro.', 'boolean' => 'O campo :attribute deve ser verdadeiro ou falso.',
    'array' => 'O campo :attribute deve ser uma lista.', 'unique' => 'O valor de :attribute já está cadastrado.',
    'confirmed' => 'A confirmação de :attribute não confere.', 'current_password' => 'Senha atual inválida.',
    'min' => ['string' => 'O campo :attribute deve conter pelo menos :min caracteres.', 'numeric' => 'O campo :attribute deve ser no mínimo :min.'],
    'max' => ['string' => 'O campo :attribute deve conter no máximo :max caracteres.', 'numeric' => 'O campo :attribute deve ser no máximo :max.', 'file' => 'O arquivo excede o limite de :max KB.', 'array' => 'O campo :attribute deve conter no máximo :max itens.'],
    'between' => ['numeric' => 'O campo :attribute deve estar entre :min e :max.'],
    'date_format' => 'O formato de :attribute deve ser :format.', 'different' => 'Os campos :attribute e :other precisam ser diferentes.',
    'distinct' => 'O campo :attribute tem valor repetido.', 'in' => 'Valor inválido para :attribute.',
    'mimes' => 'Formato de arquivo inválido.', 'file' => 'Envie um arquivo válido.', 'dimensions' => 'Dimensões da imagem inválidas.',
    'accepted' => 'Confirme a operação.', 'prohibited' => 'O campo :attribute é proibido.',
    'attributes' => ['name' => 'nome', 'email' => 'e-mail', 'password' => 'senha', 'current_password' => 'senha atual', 'avatar' => 'foto', 'code' => 'código'],
];
