<?php

namespace fdjs\ProfilePostsModeration;

/**
 * Flags contact details and banned words in deleted / edited text.
 *
 * Runs only when a log entry is written (delete / edit), never on page views.
 * Language-specific patterns (spelled-out digits, "dot" / "nokta", context
 * around short app abbreviations) can be switched on per language.
 */
class Detector
{
	const FLAG_PHONE = 'phone';
	const FLAG_EMAIL = 'email';
	const FLAG_SOCIAL = 'social';
	const FLAG_LINK = 'link';
	const FLAG_WORD = 'word';

	protected static $numberWords = [
		'tr' => [
			'sıfır' => '0', 'sifir' => '0',
			'bir' => '1',
			'iki' => '2',
			'üç' => '3', 'uc' => '3', 'üc' => '3', 'uç' => '3',
			'dört' => '4', 'dort' => '4',
			'beş' => '5', 'bes' => '5',
			'altı' => '6', 'alti' => '6',
			'yedi' => '7',
			'sekiz' => '8',
			'dokuz' => '9'
		],
		'en' => [
			'zero' => '0',
			'one' => '1',
			'two' => '2',
			'three' => '3',
			'four' => '4',
			'five' => '5',
			'six' => '6',
			'seven' => '7',
			'eight' => '8',
			'nine' => '9'
		]
	];

	/**
	 * @param string[] $texts
	 * @param array|null $settings null = board options
	 *
	 * @return string[] flags found
	 */
	public static function scan(array $texts, array $settings = null)
	{
		$settings = $settings ?: self::getSettings();
		$settings += ['tr' => true, 'en' => true];
		$flags = [];

		foreach ($texts AS $text)
		{
			$text = (string) $text;
			if ($text === '')
			{
				continue;
			}

			$plain = self::stripBbCode($text);

			// Turkish casing (I -> ı) and plain casing (I -> i) can give different
			// results ("IG", "IDIOT" vs "ISLAK"), so check every relevant variant.
			$variants = [self::lower($plain, false)];
			if ($settings['tr'])
			{
				$variants[] = self::lower($plain, true);
			}
			$variants = array_unique($variants);

			foreach ($variants AS $lower)
			{
				if (!empty($settings['phone']) && self::hasPhone($lower, $settings))
				{
					$flags[self::FLAG_PHONE] = true;
				}
				if (!empty($settings['email']) && self::hasEmail($lower, $settings))
				{
					$flags[self::FLAG_EMAIL] = true;
				}
				if (!empty($settings['social']) && self::hasSocial($lower, $settings))
				{
					$flags[self::FLAG_SOCIAL] = true;
				}
				if (!empty($settings['link']) && self::hasLink($text, $lower))
				{
					$flags[self::FLAG_LINK] = true;
				}
				if (!empty($settings['words']) && self::hasWord($lower, $settings['words']))
				{
					$flags[self::FLAG_WORD] = true;
				}
			}
		}

		return array_keys($flags);
	}

	public static function getSettings()
	{
		$options = \XF::options();

		return [
			'phone' => !empty($options->fdjsPpmDetectPhone),
			'email' => !empty($options->fdjsPpmDetectEmail),
			'social' => !empty($options->fdjsPpmDetectSocial),
			'link' => !empty($options->fdjsPpmDetectLink),
			'words' => self::parseWords(isset($options->fdjsPpmDetectWords) ? $options->fdjsPpmDetectWords : ''),
			'tr' => !empty($options->fdjsPpmDetectTurkish),
			'en' => !empty($options->fdjsPpmDetectEnglish)
		];
	}

	public static function parseWords($raw)
	{
		$words = [];
		foreach (preg_split('/\r?\n/', (string) $raw) AS $line)
		{
			// Store both casings so a word matches whichever text variant is checked.
			foreach ([false, true] AS $turkish)
			{
				$word = trim(self::lower($line, $turkish));
				if ($word !== '')
				{
					$words[$word] = $word;
				}
			}
		}

		return array_values($words);
	}

	protected static function stripBbCode($text)
	{
		// Keep URLs from [URL=...] / [EMAIL=...], drop tag names.
		$text = preg_replace('#\[(url|email)=([^\]]*)\]#iu', ' $2 ', $text);
		return preg_replace('#\[/?[a-z0-9]+(=[^\]]*)?\]#iu', ' ', $text);
	}

	protected static function lower($text, $turkish = false)
	{
		// Turkish dotted / dotless capitals before mb_strtolower (İ -> i, I -> ı).
		$text = strtr($text, $turkish ? ['İ' => 'i', 'I' => 'ı'] : ['İ' => 'i']);
		return function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
	}

	// ---------------------------------------------------------------- phone

	public static function hasPhone($lower, array $settings = [])
	{
		$settings += ['tr' => true, 'en' => true];

		// Spelled-out digits: "sıfır beş yüz...", "five five five..."
		$map = [];
		if ($settings['tr'])
		{
			$map += self::$numberWords['tr'];
		}
		if ($settings['en'])
		{
			$map += self::$numberWords['en'];
		}

		$digits = $lower;
		if ($map)
		{
			$words = implode('|', array_map(function ($w) { return preg_quote($w, '/'); }, array_keys($map)));
			$digits = preg_replace_callback(
				'/(?<!\p{L})(' . $words . ')(?!\p{L})/u',
				function ($m) use ($map) { return $map[$m[1]]; },
				$digits
			);
		}

		// Drop separators between digits: "0 532-123 45 67" -> "05321234567"
		$digits = preg_replace('/(?<=\d)[\s.\-_\/\\\\()*,+|]+(?=\d)/u', '', $digits);

		// Any language: international format with "+" or "00"
		if (preg_match('/(?:\+|(?<!\d)00)\d{10,15}(?!\d)/', $digits))
		{
			return true;
		}

		// Turkey: (+90|0)? + 10 digits (area code 2xx-5xx / mobile)
		if ($settings['tr'] && preg_match('/(?<!\d)(?:90|0)?[2-5]\d{9}(?!\d)/', $digits))
		{
			return true;
		}

		if ($settings['en'])
		{
			// North America: (1)? NXX NXX XXXX
			if (preg_match('/(?<!\d)1?[2-9]\d{2}[2-9]\d{6}(?!\d)/', $digits))
			{
				return true;
			}
			// UK and similar national formats: 0 + 9-10 digits
			if (preg_match('/(?<!\d)0[1-9]\d{8,9}(?!\d)/', $digits))
			{
				return true;
			}
		}

		return false;
	}

	// ---------------------------------------------------------------- email

	public static function hasEmail($lower, array $settings = [])
	{
		$settings += ['tr' => true, 'en' => true];

		if (preg_match('/[a-z0-9._%+\-]+@[a-z0-9\-]+(?:\.[a-z0-9\-]+)*\.[a-z]{2,}/u', $lower))
		{
			return true;
		}

		$at = ['\(at\)', '\[at\]'];
		$dot = ['\(dot\)', '\[dot\]'];
		if ($settings['en'])
		{
			$at[] = '\s+at\s+';
			$dot[] = '\s+dot\s+';
		}
		if ($settings['tr'])
		{
			$at[] = '\s+et\s+';
			$dot[] = '\s+nokta\s+';
		}

		$pattern = '/[a-z0-9._%+\-]+\s*(?:@|' . implode('|', $at) . ')\s*[a-z0-9\-]+\s*(?:\.|' . implode('|', $dot) . ')\s*[a-z]{2,}/u';
		if (preg_match($pattern, $lower))
		{
			return true;
		}

		return (bool) preg_match('/(?<!\p{L})(gmail|hotmail|outlook|yandex|icloud|yahoo|protonmail|proton\.me|mynet)(?!\p{L})/u', $lower);
	}

	// --------------------------------------------------------------- social

	public static function hasSocial($lower, array $settings = [])
	{
		$settings += ['tr' => true, 'en' => true];

		// Unambiguous full names: always flagged.
		$long = '/(?<![\p{L}\d])('
			. 'whats\s*app|watsap|vatsap|vatsapp|whatsap|wa\.me'
			. '|telegram|telegam|t\.me'
			. '|insta(gram)?|ınsta(gram)?'
			. '|snapchat|discord|facebook|tik\s*tok|twitter|x\.com|skype'
			. ')(?![\p{L}\d])/u';

		if (preg_match($long, $lower))
		{
			return true;
		}

		// Short abbreviations are ambiguous ("dc", "ig", "bip"...), so they are only
		// flagged in a contact context. Language-neutral context: "ig: name", "tg=name".
		$short = '(?:wp|wsp|wa|ig|tg|dc|bip|snap|face|signal)';
		if (preg_match('/(?<![\p{L}\d])' . $short . '\s*[:=]/u', $lower))
		{
			return true;
		}

		if ($settings['tr'])
		{
			// "wp'den yaz", "dc den ekle", "tg yaz", "dc nick ali".
			// "fb" (Fenerbahçe) and "tw" are deliberately not in the Turkish list.
			$context = '(?:'
				. '\s*[\'’]?\s*(?:den|dan|ten|tan|de|da|te|ta)(?![\p{L}])'
				. '|\s+(?:\S+\s+){0,2}?(?:yaz|ekle|ulaş|ulas|adres|numara|hesab|id(?![\p{L}])|nick|kullanıcı|kullanici)'
				. ')';

			if (preg_match('/(?<![\p{L}\d])' . $short . $context . '/u', $lower))
			{
				return true;
			}
		}

		if ($settings['en'])
		{
			// "add me on ig", "dm me on snap", "hit me up on wa", "ig handle", "my snap is ..."
			$shortEn = '(?:wp|wsp|wa|ig|tg|dc|snap|face|fb|tw|signal)';
			$prefix = '(?:add\s+me\s+on|dm\s+me\s+on|message\s+me\s+on|text\s+me\s+on|hit\s+me\s+up\s+on|find\s+me\s+on|reach\s+me\s+on)';
			$suffix = '(?:\s+(?:handle|username|user\s*name|id)(?![\p{L}]))';

			if (preg_match('/' . $prefix . '\s+' . $shortEn . '(?![\p{L}\d])/u', $lower)
				|| preg_match('/(?<![\p{L}\d])' . $shortEn . $suffix . '/u', $lower)
				|| preg_match('/(?<![\p{L}\d])my\s+' . $shortEn . '\s+is(?![\p{L}])/u', $lower)
			)
			{
				return true;
			}
		}

		// Unresolved @handle (XenForo mentions are stored as [USER] BB code, so they never reach here).
		return (bool) preg_match('/(?<![\p{L}\d._])@[a-z0-9_.]{3,30}/u', $lower);
	}

	// ----------------------------------------------------------------- link

	public static function hasLink($raw, $lower)
	{
		if (preg_match('#\[url#i', $raw))
		{
			return true;
		}

		return (bool) preg_match('#(https?://|www\.|(?<![\p{L}\d@.\-])[a-z0-9\-]{2,}\s*\.\s*(com|net|org|tr|io|me|co|info|xyz|link|ly|uk|us|de)(?![\p{L}\d]))#u', $lower);
	}

	// ---------------------------------------------------------------- words

	public static function hasWord($lower, array $words)
	{
		foreach ($words AS $word)
		{
			if ($word !== '' && strpos($lower, $word) !== false)
			{
				return true;
			}
		}

		return false;
	}
}
