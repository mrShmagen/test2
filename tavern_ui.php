<?php
/** Presentation-only category mapping. Specific names precede common ones. */
function pv_tavern_art(string $name, int $id=0): string {
    if ($id===9 || preg_match('/бутыл|баноч|фасован.*пив/iu',$name)) return 'bottled';
    foreach ([
        'shrimp'=>'/кревет/iu', 'ice'=>'/морожен/iu', 'seeds'=>'/сем[её]ч|семен[а-я]* подсолнеч/iu',
        'sweets'=>'/слад|кондитер|шоколад|конфет|мармелад/iu', 'chips'=>'/чипс/iu',
        'drink'=>'/сидр|коктейл|медовух|виски|колад|напит|лимонад|сок|квас/iu',
        'beer'=>'/разлив|пив/iu',
        'fishsnack'=>'/рыб.*снек|снек.*рыб|рыб.*закус|закус.*рыб|анчоус|полосатик|кальмар|паутинк|морепродукт/iu',
        'fish'=>'/рыб/iu', 'food'=>'/мяс|куриц|говядин|сулугуни|сыр/iu',
        'snack'=>'/снек|закус|орех|сухар|арахис|фисташ/iu'
    ] as $art=>$pattern) {
        if (preg_match($pattern,$name)) return $art;
    }
    return 'other';
}
