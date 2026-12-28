<x-mail::message>
# Primili smo tvoj raskid ugovora

Ovo je potvrda da smo primili tvoju izjavu o jednostranom raskidu ugovora. Spremi je.

@include('mail.raskid-podaci')

Proizvod pošalji najkasnije 14 dana od podnošenja izjave na adresu: {{ \App\Models\Setting::get('company') }}, {{ \App\Models\Setting::get('address') }}. Izravni trošak vraćanja plaćaš ti. Ako paket još nisi preuzeo ili preuzela, ne trebaš ga preuzeti.

Plaćeni iznos vraćamo najkasnije 14 dana od primitka izjave, a možemo pričekati dok nam proizvod ne stigne ili dok ne pošalješ dokaz da je poslan.

Pitanja? Nazovi {{ \App\Support\Shop::phone() }} ili odgovori na ovu poruku.
</x-mail::message>
