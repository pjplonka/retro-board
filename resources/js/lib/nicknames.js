/*
 * Random nicknames for people entering for the first time: an adjective and a noun.
 * All nouns are masculine, so any adjective agrees with any noun and they mix freely.
 */
const ADJECTIVES = [
    'Zwinny', 'Mądry', 'Odważny', 'Wesoły', 'Spokojny', 'Bystry', 'Szybki', 'Cichy', 'Dzielny', 'Sprytny',
    'Pogodny', 'Ciekawski', 'Uważny', 'Rześki', 'Zuchwały', 'Łagodny', 'Kreatywny', 'Pracowity', 'Uprzejmy', 'Tajemniczy',
    'Elegancki', 'Energiczny', 'Figlarny', 'Genialny', 'Gadatliwy', 'Hojny', 'Imponujący', 'Jowialny', 'Kolorowy', 'Leniwy',
    'Marzycielski', 'Niezłomny', 'Nocny', 'Optymistyczny', 'Puszysty', 'Pomysłowy', 'Rozważny', 'Roztropny', 'Senny', 'Skromny',
    'Śmiały', 'Świetlisty', 'Towarzyski', 'Uśmiechnięty', 'Wytrwały', 'Wyluzowany', 'Zadumany', 'Zaradny', 'Zielony', 'Złoty',
    'Błękitny', 'Cierpliwy', 'Czujny', 'Dostojny', 'Filozoficzny', 'Galaktyczny', 'Kosmiczny', 'Mężny', 'Pyszny', 'Sympatyczny',
    'Ambitny', 'Beztroski', 'Błyskotliwy', 'Charyzmatyczny', 'Ciepły', 'Dowcipny', 'Dziarski', 'Fantastyczny', 'Gwiezdny', 'Honorowy',
    'Jasny', 'Kapitalny', 'Legendarny', 'Lśniący', 'Magiczny', 'Majestatyczny', 'Niezawodny', 'Nieuchwytny', 'Ognisty', 'Oryginalny',
    'Pewny', 'Piękny', 'Pilny', 'Promienny', 'Radosny', 'Rezolutny', 'Rubinowy', 'Rycerski', 'Srebrny', 'Stalowy',
    'Szlachetny', 'Szmaragdowy', 'Turbo', 'Uroczy', 'Waleczny', 'Wspaniały', 'Wybitny', 'Zachwycony', 'Zielonooki', 'Żwawy',
];

const NOUNS = [
    'Bóbr', 'Lis', 'Jeż', 'Borsuk', 'Wilk', 'Żubr', 'Sokół', 'Kruk', 'Dzik', 'Łoś',
    'Rys', 'Zając', 'Puchacz', 'Jeleń', 'Kot', 'Pingwin', 'Delfin', 'Szop', 'Lew', 'Kameleon',
    'Tygrys', 'Niedźwiedź', 'Słoń', 'Żółw', 'Wieloryb', 'Orzeł', 'Bocian', 'Flaming', 'Paw', 'Gołąb',
    'Wróbel', 'Dzięcioł', 'Łabędź', 'Pelikan', 'Koliber', 'Tukan', 'Struś', 'Kangur', 'Koala', 'Leniwiec',
    'Pancernik', 'Mrówkojad', 'Hipopotam', 'Nosorożec', 'Gepard', 'Lampart', 'Jaguar', 'Szympans', 'Goryl', 'Lemur',
    'Wombat', 'Dziobak', 'Królik', 'Chomik', 'Kret', 'Nietoperz', 'Krab', 'Rekin', 'Konik morski', 'Smok',
    'Jednorożec', 'Feniks', 'Gryf', 'Yeti', 'Kosmita', 'Robot', 'Pirat', 'Ninja', 'Samuraj', 'Wiking',
    'Rycerz', 'Czarodziej', 'Alchemik', 'Astronauta', 'Kapitan', 'Odkrywca', 'Podróżnik', 'Detektyw', 'Wynalazca', 'Kucharz',
    'Ogrodnik', 'Latarnik', 'Żeglarz', 'Pilot', 'Strażnik', 'Bard', 'Mag', 'Druid', 'Szeryf', 'Kowboj',
    'Bałwan', 'Kaktus', 'Meteor', 'Kaczor', 'Wulkan', 'Huragan', 'Grzyb', 'Dąb', 'Ziemniak', 'Pierożek',
];

const unique = (list) => [...new Set(list)];
const adjectives = unique(ADJECTIVES);
const nouns = unique(NOUNS);

function pick(list) {
    return list[Math.floor(Math.random() * list.length)];
}

/**
 * Draws a nickname nobody in `taken` uses yet (case-insensitive).
 * Falls back to adding a number in the practically impossible case that all are taken.
 */
export function randomNickname(taken = []) {
    const used = new Set(taken.map((name) => name.toLocaleLowerCase('pl')));

    for (let attempt = 0; attempt < 200; attempt++) {
        const nickname = `${pick(adjectives)} ${pick(nouns)}`;
        if (!used.has(nickname.toLocaleLowerCase('pl'))) {
            return nickname;
        }
    }

    return `${pick(adjectives)} ${pick(nouns)} ${Math.floor(Math.random() * 900) + 100}`;
}

export const NICKNAME_COMBINATIONS = adjectives.length * nouns.length;
