<?php

/**
 * Pravila za uvoz oglasa s OLX-a, prema robi koju trgovina prodaje. Adresa OLX trgovine je u Postavkama trgovine.
 * Sve može ostati prazno: tada se svaka OLX kategorija prvo predloži za potvrdu.
 * Popunjen primjer je u tests/Feature/OlxTest.php.
 */
return [
    // Dijelovi naziva OLX kategorija za koje se kategorija pogađa po sličnim proizvodima, bez pitanja.
    'known_categories' => [],

    // OLX kategorija koja uvijek ide na isto mjesto: ['contains' => 'dio naziva', 'to' => ['glavna-kategorija', 'podkategorija'], 'accessory' => true].
    // „accessory“ nije obavezan i znači da pravilo važi samo za oglase s riječju iz „accessory_word“.
    'category_rules' => [],

    // Riječ po kojoj se dodatna oprema odvaja od glavne robe, npr. punjac kod baterija.
    'accessory_word' => null,

    // Riječi koje znače isto, malim slovima i bez kvačica: ['punjaci' => 'punjac'].
    'synonyms' => [],

    // Marke koje OLX ne prepoznaje sam.
    'brands' => [],

    // Riječi koje se u nazivu ispravljaju, malim slovima: ['orginalni' => 'originalni'].
    'words' => [],

    // Karakteristike koje se čitaju iz naziva: ['napon' => ['name' => 'Napon', 'units' => ['V']]].
    'specs' => [],

    // Savjet na kraju opisa, prvi koji odgovara nazivu: ['punja|adapter' => 'Prije narudžbe usporedi napon.'].
    'advice' => [],
];
