<?php
/**
 * Sharing questions with other sites: this site's channel, its keys and its feed.
 *
 * Another site (tipworld.org, through the Pulse Question companion plugin) asks for
 * /wp-json/pulse-question/v1/feed about once a day with a key made under Settings → Sharing, and
 * keeps the recent questions it gets. Without a key the feed answers 401.
 *
 * @package PulseQuestion
 */

declare(strict_types=1);

namespace PulseQuestion\Sharing;

use PulseQuestion\Vendor\Bignall\WPSiteSync\Channel;
use PulseQuestion\Vendor\Bignall\WPSiteSync\FeedRoute;
use PulseQuestion\Vendor\Bignall\WPSiteSync\Keys;

final class Share {

	/** The channel's id: names its options (pulse_question_share_keys), key prefix and header (X-PULSE-QUESTION-Key). */
	public const ID = 'pulse_question';

	private static ?Channel $channel = null;

	private static ?Keys $keys = null;

	public static function init(): void {
		add_action( 'rest_api_init', array( self::class, 'route' ) );
	}

	public static function channel(): Channel {
		return self::$channel ??= new Channel( self::ID, 'pulse-question/v1', '/feed', 'daily', DAY_IN_SECONDS );
	}

	public static function keys(): Keys {
		return self::$keys ??= new Keys( self::channel() );
	}

	/** The feed route. On rest_api_init. */
	public static function route(): void {
		FeedRoute::register(
			self::channel(),
			self::keys(),
			static fn (): array => Feed::build(),
			__( 'This site shares its questions only with a sharing key. Make one in Questions → Settings → Sharing on this site.', 'pulse-question' )
		);
	}
}
