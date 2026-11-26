<?php

use App\Rules\StorableText;
use Illuminate\Support\Facades\Validator;

it('accepts text the utf8 (3-byte) legacy columns can hold', function (string $text) {
    expect(Validator::make(['v' => $text], ['v' => [new StorableText]])->passes())->toBeTrue();
})->with(['Pargat Singh', "D'Souza & Sons", 'ਪਰਗਟ ਸਿੰਘ', 'परगट सिंह', '₹ 25,000 – “quoted”']);

it('refuses emoji and other 4-byte characters, which MySQL utf8 turns into ????', function (string $text) {
    $validator = Validator::make(['v' => $text], ['v' => [new StorableText]]);

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->first('v'))->toContain('emoji');
})->with(["Pargat \u{1F600}", "\u{1F69A} bus", "math \u{1D400}"]);
