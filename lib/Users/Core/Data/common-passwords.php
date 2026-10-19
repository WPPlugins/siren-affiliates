<?php
defined('ABSPATH') || exit;


/**
 * Words and strings that passwords are most often built from.
 *
 * Read by {@see \Siren\Users\Core\Services\PasswordPolicy}. The policy already
 * asks for twelve characters, so the short entries here are not checked as
 * whole passwords. They are checked as the core of one: the password with
 * digits and symbols trimmed from both ends and common letter swaps undone.
 * "P@ssw0rd2024!" reduces to "password" and is refused.
 *
 * Keep entries lowercase, letters and digits only.
 *
 * @return string[]
 */
return [
    // The usual suspects.
    'password', 'passwort', 'passw', 'pass', 'pwd', 'passphrase', 'passcode', 'secret', 'letmein', 'welcome',
    'login', 'signin', 'access', 'changeme', 'changeit', 'default', 'temp', 'temporary', 'test', 'testing',
    'tester', 'demo', 'sample', 'example', 'guest', 'user', 'username', 'admin', 'administrator', 'root',
    'master', 'superuser', 'sysadmin', 'manager', 'support', 'office', 'company', 'business', 'account',
    // Keyboard walks and runs.
    'qwerty', 'qwertyuiop', 'qwertz', 'azerty', 'asdf', 'asdfgh', 'asdfghjkl', 'zxcvbn', 'zxcvbnm',
    'qazwsx', 'qazwsxedc', 'wsxedc', 'qweasd', 'qweasdzxc', 'abc', 'abcd', 'abcdef', 'abcdefg', 'abcdefgh',
    'iqaz', 'ixsw', 'poiuyt', 'lkjhgf', 'mnbvcx',
    // Affection, names and hobbies that top every breach list.
    'iloveyou', 'loveyou', 'ilove', 'lovely', 'love', 'sunshine', 'princess', 'prince', 'dragon', 'monkey',
    'shadow', 'superman', 'batman', 'spiderman', 'pokemon', 'starwars', 'football', 'baseball', 'basketball',
    'soccer', 'hockey', 'liverpool', 'arsenal', 'chelsea', 'michael', 'jennifer', 'jessica', 'ashley',
    'daniel', 'charlie', 'thomas', 'jordan', 'hunter', 'ranger', 'buster', 'harley', 'tigger', 'ginger',
    'pepper', 'cookie', 'chocolate', 'summer', 'winter', 'spring', 'autumn', 'flower', 'freedom', 'whatever',
    'trustno', 'killer', 'hello', 'helloworld', 'computer', 'internet', 'mustang', 'ferrari', 'mercedes',
    'corvette', 'cheese', 'banana', 'orange', 'purple', 'matrix', 'ninja', 'wizard', 'google', 'facebook',
    'monday', 'friday', 'january', 'december',
    // This product.
    'siren', 'sirenaffiliates', 'novatorius', 'affiliate', 'affiliates', 'partner', 'partners', 'referral',
    // Long ones seen as whole passwords.
    'passwordpassword', 'letmeinletmein', 'correcthorsebatterystaple', 'thisisapassword', 'thisismypassword',
    'mypassword', 'newpassword', 'oldpassword', 'yourpassword', 'adminadmin', 'adminpassword', 'passwordadmin',
    'welcomeback', 'welcomehome', 'iloveyouforever', 'ilovemyfamily', 'administrator1', 'qwertyqwerty',
    'qwertyasdfgh', 'asdfghjklqwe', 'onetwothreefour', 'pleaseletmein', 'opensesame', 'donotenter',
];
