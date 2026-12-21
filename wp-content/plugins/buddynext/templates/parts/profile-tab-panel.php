<?php
/**
 * BuddyNext template part: profile-tab-panel.
 *
 * Renders the tab-content container for the profile-view page. The
 * existing behavior renders all known panel shells (`posts`, `replies`,
 * `media`, `likes`, `discussions`) and lets the Interactivity API show
 * the active one via the `hidden` attribute on `[data-tab-panel]` nodes.
 * The seam for bridge/Pro additions is `buddynext_part_profile_tab_panel_after`.
 *
 * @package BuddyNext
 * @since   1.1.0
 *
 * @var string $active_tab        Required. Slug of the active tab. Default `posts`.
 * @var int    $profile_user_id   Required. ID of the profile being viewed.
 * @var int    $viewer_id         Optional. ID of the current viewer.
 * @var bool   $is_owner          Optional. Whether viewer owns this profile.
 * @var string $display_name      Optional. Profile display name (used in empty states).
 * @var array  $recent_posts      Optional. Rows for the Posts panel.
 * @var array  $user_replies      Optional. Rows for the Replies panel.
 * @var array  $user_media        Optional. Rows for the Media panel.
 * @var array  $user_likes        Optional. Rows for the Likes panel.
 * @var array  $jt_discussions    Optional. Rows for the Jetonomy Discussions panel.
 * @var bool   $show_discussions  Optional. Whether the Discussions panel is rendered.
 * @var array  $classes           Optional. Extra CSS classes appended to `.bn-pf-tab-content`.
 *
 * Fires:
 *   - do_action( 'buddynext_part_profile_tab_panel_before', $args )
 *   - do_action( 'buddynext_part_profile_tab_panel_after',  $args )
 *
 * Filters:
 *   - apply_filters( 'buddynext_part_profile_tab_panel_args',    array $args )
 *   - apply_filters( 'buddynext_part_profile_tab_panel_classes', array $classes, array $args )
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

$args = array(
	'active_tab'               => isset( $active_tab ) ? (string) $active_tab : 'posts',
	'about_html'               => isset( $about_html ) ? (string) $about_html : '',
	'profile_user_id'          => isset( $profile_user_id ) ? (int) $profile_user_id : 0,
	'viewer_id'                => isset( $viewer_id ) ? (int) $viewer_id : 0,
	'is_owner'                 => isset( $is_owner ) ? (bool) $is_owner : false,
	'display_name'             => isset( $display_name ) ? (string) $display_name : '',
	'recent_posts'             => isset( $recent_posts ) && is_array( $recent_posts ) ? $recent_posts : array(),
	'scheduled_posts'          => isset( $scheduled_posts ) && is_array( $scheduled_posts ) ? $scheduled_posts : array(),
	'user_replies'             => isset( $user_replies ) && is_array( $user_replies ) ? $user_replies : array(),
	'user_media'               => isset( $user_media ) && is_array( $user_media ) ? $user_media : array(),
	'user_likes'               => isset( $user_likes ) && is_array( $user_likes ) ? $user_likes : array(),
	'jt_discussions'           => isset( $jt_discussions ) && is_array( $jt_discussions ) ? $jt_discussions : array(),
	'show_discussions'         => isset( $show_discussions ) ? (bool) $show_discussions : false,
	'follower_users'           => isset( $follower_users ) && is_array( $follower_users ) ? $follower_users : array(),
	'following_users'          => isset( $following_users ) && is_array( $following_users ) ? $following_users : array(),
	'connection_users'         => isset( $connection_users ) && is_array( $connection_users ) ? $connection_users : array(),
	'pending_follow_users'     => isset( $pending_follow_users ) && is_array( $pending_follow_users ) ? $pending_follow_users : array(),
	'pending_connection_users' => isset( $pending_connection_users ) && is_array( $pending_connection_users ) ? $pending_connection_users : array(),
	'classes'                  => isset( $classes ) ? (array) $classes : array(),
);

/** Sanitized partial arguments. @var array<string,mixed> $args */
$args = (array) apply_filters( 'buddynext_part_profile_tab_panel_args', $args );

$bn_classes = array_merge( array( 'bn-pf-tab-content' ), array_filter( (array) $args['classes'], 'is_string' ) );
/** Computed root-class list. @var array<int,string> $bn_classes */
$bn_classes = (array) apply_filters( 'buddynext_part_profile_tab_panel_classes', $bn_classes, $args );
$bn_class   = trim(
	implode(
		' ',
		array_unique(
			array_filter(
				$bn_classes,
				static function ( $c ) {
					return is_string( $c ) && '' !== $c;
				}
			)
		)
	)
);

$bn_pf_uid              = (int) $args['profile_user_id'];
$bn_pf_viewer           = (int) $args['viewer_id'];
$bn_pf_is_owner         = (bool) $args['is_owner'];
$bn_pf_name             = (string) $args['display_name'];
$bn_pf_about_html       = (string) $args['about_html'];
$bn_recent_posts        = (array) $args['recent_posts'];
$bn_scheduled_posts     = (array) $args['scheduled_posts'];
$bn_user_replies        = (array) $args['user_replies'];
$bn_user_media          = (array) $args['user_media'];
$bn_user_likes          = (array) $args['user_likes'];
$bn_jt_disc             = (array) $args['jt_discussions'];
$bn_followers           = (array) $args['follower_users'];
$bn_following           = (array) $args['following_users'];
$bn_connections         = (array) $args['connection_users'];
$bn_pending_follows     = (array) $args['pending_follow_users'];
$bn_pending_connections = (array) $args['pending_connection_users'];

// Reactive single-source visibility: each panel carries its own context
// (tabSlug) and inherits the profile region's context.activeTab (seeded
// server-side from the route action). The Interactivity getter
// state.isActiveTab (c.activeTab === c.tabSlug) reveals exactly the active
// panel via data-wp-bind--hidden="!state.isActiveTab" — deep links work on the
// initial server render (activeTab is seeded), and tab clicks repaint reactively
// without any DOM toggling. $bn_pf_panel_ctx builds the per-panel context JSON.
$bn_pf_active    = (string) $args['active_tab'];
$bn_pf_panel_ctx = static fn( string $bn_slug ): string => (string) wp_json_encode( array( 'tabSlug' => $bn_slug ) );

do_action( 'buddynext_part_profile_tab_panel_before', $args );
?>
		<!-- Tab panels container -->
		<div class="<?php echo esc_attr( $bn_class ); ?>">

			<!-- Posts list (default tab) -->
			<div class="bn-profile-posts-panel" id="<?php echo esc_attr( buddynext_nav_panel_id( 'posts' ) ); ?>" data-tab-panel="posts" data-wp-context='<?php echo esc_attr( $bn_pf_panel_ctx( 'posts' ) ); ?>' data-wp-bind--hidden="!state.isActiveTab" <?php echo 'posts' === $bn_pf_active ? '' : 'hidden'; ?>>
			<?php if ( $bn_pf_is_owner ) : ?>
				<?php
				// Profile owner can post directly from their activity tab — the same
				// composer the home feed uses (self-contained Interactivity context).
				buddynext_get_template(
					'partials/composer.php',
					array(
						'space_id'        => null,
						'current_user_id' => $bn_pf_viewer,
					)
				);
				?>
			<?php endif; ?>
			<?php if ( $bn_recent_posts ) : ?>
				<?php
				foreach ( $bn_recent_posts as $post_arr ) {
					// Decode media_ids JSON string for the post-card partial.
					if ( isset( $post_arr['media_ids'] ) && is_string( $post_arr['media_ids'] ) ) {
						$post_arr['media_ids'] = json_decode( $post_arr['media_ids'], true );
					}
					buddynext_get_template(
						'partials/post-card.php',
						array(
							'post'            => $post_arr,
							'current_user_id' => $bn_pf_viewer,
							'context'         => 'profile',
						)
					);
				}
				?>
			<?php else : ?>
				<div class="bn-empty-state">
					<div class="bn-empty-icon" aria-hidden="true"><?php buddynext_icon( 'edit' ); ?></div>
					<div class="bn-empty-title">
						<?php
						echo esc_html(
							$bn_pf_is_owner
								? __( 'You have not posted anything yet.', 'buddynext' )
								: sprintf(
									/* translators: %s: member display name */
									__( '%s has not posted anything yet.', 'buddynext' ),
									$bn_pf_name
								)
						);
						?>
					</div>
				</div>
			<?php endif; ?>
			</div><!-- /.bn-profile-posts-panel -->

			<!-- Scheduled tab content — owner-only; the member's queued future posts. -->
			<?php if ( $bn_pf_is_owner ) : ?>
			<div class="bn-profile-tab-panel bn-profile-scheduled-panel" id="<?php echo esc_attr( buddynext_nav_panel_id( 'scheduled' ) ); ?>" data-tab-panel="scheduled" data-wp-context='<?php echo esc_attr( $bn_pf_panel_ctx( 'scheduled' ) ); ?>' data-wp-bind--hidden="!state.isActiveTab" <?php echo 'scheduled' === $bn_pf_active ? '' : 'hidden'; ?>>
				<?php if ( $bn_scheduled_posts ) : ?>
					<?php
					foreach ( $bn_scheduled_posts as $bn_sched_post ) {
						if ( isset( $bn_sched_post['media_ids'] ) && is_string( $bn_sched_post['media_ids'] ) ) {
							$bn_sched_post['media_ids'] = json_decode( $bn_sched_post['media_ids'], true );
						}
						buddynext_get_template(
							'partials/post-card.php',
							array(
								'post'            => $bn_sched_post,
								'current_user_id' => $bn_pf_viewer,
								'context'         => 'profile',
							)
						);
					}
					?>
				<?php else : ?>
					<div class="bn-empty-state">
						<div class="bn-empty-icon" aria-hidden="true"><?php buddynext_icon( 'clock' ); ?></div>
						<div class="bn-empty-title"><?php esc_html_e( 'You have no scheduled posts.', 'buddynext' ); ?></div>
					</div>
				<?php endif; ?>
			</div><!-- /.bn-profile-scheduled-panel -->
			<?php endif; ?>

			<!-- About tab content — profile details, moved out of the always-on column. -->
			<?php if ( '' !== $bn_pf_about_html ) : ?>
			<div class="bn-profile-tab-panel bn-pf-about-panel" id="<?php echo esc_attr( buddynext_nav_panel_id( 'about' ) ); ?>" data-tab-panel="about" data-wp-context='<?php echo esc_attr( $bn_pf_panel_ctx( 'about' ) ); ?>' data-wp-bind--hidden="!state.isActiveTab" <?php echo 'about' === $bn_pf_active ? '' : 'hidden'; ?>>
				<?php echo $bn_pf_about_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pre-rendered about-cards markup; escaped at source by the FieldType engine + esc_html(). ?>
			</div>
			<?php endif; ?>

			<!-- Replies tab content -->
			<div class="bn-profile-tab-panel" id="<?php echo esc_attr( buddynext_nav_panel_id( 'replies' ) ); ?>" data-tab-panel="replies" data-wp-context='<?php echo esc_attr( $bn_pf_panel_ctx( 'replies' ) ); ?>' data-wp-bind--hidden="!state.isActiveTab" <?php echo 'replies' === $bn_pf_active ? '' : 'hidden'; ?>>
				<?php if ( $bn_user_replies ) : ?>
					<?php
					foreach ( $bn_user_replies as $reply ) :
						// Link each reply back to the activity it was posted on
						// (/p/{id}/ renders the post + its comment thread), so the
						// Replies tab is a navigable history, not a dead list.
						$bn_reply_url = \BuddyNext\Core\PageRouter::post_url( (int) $reply->object_id );
						?>
					<a class="bn-reply-card bn-reply-card--link" href="<?php echo esc_url( $bn_reply_url ); ?>">
						<div class="bn-reply-card__meta">
							<?php buddynext_icon( 'message-circle' ); ?>
							<span><?php echo esc_html( sprintf( /* translators: %s: author name */ __( 'Replied to %s', 'buddynext' ), $reply->post_author_name ) ); ?></span>
							<span class="bn-reply-card__time"><?php echo buddynext_time_ago( (string) $reply->created_at ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- buddynext_time_ago() returns esc_html()'d output. ?></span>
						</div>
						<div class="bn-reply-card__content"><?php echo wp_kses_post( wp_trim_words( $reply->content, 30 ) ); ?></div>
						<div class="bn-reply-card__context"><?php echo wp_kses_post( wp_trim_words( $reply->post_content, 15 ) ); ?></div>
					</a>
					<?php endforeach; ?>
				<?php else : ?>
					<div class="bn-empty-state">
						<div class="bn-empty-icon" aria-hidden="true"><?php buddynext_icon( 'message-circle' ); ?></div>
						<div class="bn-empty-title"><?php esc_html_e( 'No replies yet.', 'buddynext' ); ?></div>
					</div>
				<?php endif; ?>
			</div>

			<!-- Media tab content -->
			<div class="bn-profile-tab-panel" id="<?php echo esc_attr( buddynext_nav_panel_id( 'media' ) ); ?>" data-tab-panel="media" data-wp-context='<?php echo esc_attr( $bn_pf_panel_ctx( 'media' ) ); ?>' data-wp-bind--hidden="!state.isActiveTab" <?php echo 'media' === $bn_pf_active ? '' : 'hidden'; ?>>
				<?php
				// Full media surface: Media | Albums sub-nav, the owner upload
				// composer + gallery, and the albums UI (cards/create/detail/picker).
				// BuddyNext owns the whole experience; no WPMediaVerse markup/JS.
				buddynext_get_template(
					'partials/media-tab.php',
					array(
						'bn_mt_owner_id'  => $bn_pf_uid,
						'bn_mt_is_owner'  => $bn_pf_is_owner,
						'bn_mt_media_ids' => (array) $bn_user_media,
					)
				);
				?>
			</div>

			<!-- Likes tab content -->
			<div class="bn-profile-tab-panel" id="<?php echo esc_attr( buddynext_nav_panel_id( 'likes' ) ); ?>" data-tab-panel="likes" data-wp-context='<?php echo esc_attr( $bn_pf_panel_ctx( 'likes' ) ); ?>' data-wp-bind--hidden="!state.isActiveTab" <?php echo 'likes' === $bn_pf_active ? '' : 'hidden'; ?>>
				<?php if ( $bn_user_likes ) : ?>
					<?php
					// Render each liked post through the full post-card partial so the
					// Likes tab shows it exactly as in the feed — media, link previews,
					// reactions and all — instead of a text-only summary card.
					foreach ( $bn_user_likes as $liked_arr ) {
						$liked_arr = (array) $liked_arr;
						if ( isset( $liked_arr['media_ids'] ) && is_string( $liked_arr['media_ids'] ) ) {
							$liked_arr['media_ids'] = json_decode( $liked_arr['media_ids'], true );
						}
						buddynext_get_template(
							'partials/post-card.php',
							array(
								'post'            => $liked_arr,
								'current_user_id' => $bn_pf_viewer,
								'context'         => 'profile',
							)
						);
					}
					?>
				<?php else : ?>
					<div class="bn-empty-state">
						<div class="bn-empty-icon" aria-hidden="true"><?php buddynext_icon( 'heart' ); ?></div>
						<div class="bn-empty-title"><?php esc_html_e( 'No liked posts yet.', 'buddynext' ); ?></div>
					</div>
				<?php endif; ?>
			</div>

			<!-- Discussions tab content (Jetonomy) -->
			<?php if ( (bool) $args['show_discussions'] ) : ?>
			<div class="bn-profile-tab-panel" id="<?php echo esc_attr( buddynext_nav_panel_id( 'discussions' ) ); ?>" data-tab-panel="discussions" data-wp-context='<?php echo esc_attr( $bn_pf_panel_ctx( 'discussions' ) ); ?>' data-wp-bind--hidden="!state.isActiveTab" <?php echo 'discussions' === $bn_pf_active ? '' : 'hidden'; ?>>
				<?php if ( $bn_jt_disc ) : ?>
					<?php
					foreach ( $bn_jt_disc as $disc ) :
						$disc_space_slug = '' !== (string) $disc->space_slug ? (string) $disc->space_slug : 'general';
						$disc_space_name = '' !== (string) $disc->space_name ? (string) $disc->space_name : __( 'General', 'buddynext' );
						?>
					<a href="<?php echo esc_url( home_url( '/community/s/' . $disc_space_slug . '/t/' . $disc->slug . '/' ) ); ?>" class="bn-reply-card bn-reply-card--link bn-reply-card--avatar">
						<span class="bn-reply-card__avatar" aria-hidden="true">
							<img src="<?php echo esc_url( get_avatar_url( $bn_pf_uid, array( 'size' => 80 ) ) ); ?>" alt="" loading="lazy" width="40" height="40" />
						</span>
						<div class="bn-reply-card__meta">
							<span><?php echo esc_html( $disc_space_name ); ?></span>
							<span class="bn-reply-card__time"><?php echo esc_html( sprintf( /* translators: %s: human-readable time difference, e.g. "3 hours" */ __( '%s ago', 'buddynext' ), human_time_diff( strtotime( $disc->created_at ) ) ) ); ?></span>
						</div>
						<div class="bn-reply-card__content bn-reply-card__content--strong"><?php echo esc_html( $disc->title ); ?></div>
						<div class="bn-reply-card__context">
							<?php
							$bn_ptp_rc = (int) $disc->reply_count;
							/* translators: %d: number of replies */ printf( esc_html( _n( '%d reply', '%d replies', $bn_ptp_rc, 'buddynext' ) ), (int) $bn_ptp_rc );
							?>
							<span aria-hidden="true">&middot;</span>
							<?php
							$bn_ptp_vc = (int) $disc->vote_score;
							/* translators: %d: number of votes */ printf( esc_html( _n( '%d vote', '%d votes', $bn_ptp_vc, 'buddynext' ) ), (int) $bn_ptp_vc );
							?>
						</div>
					</a>
					<?php endforeach; ?>
				<?php else : ?>
					<div class="bn-empty-state">
						<div class="bn-empty-icon" aria-hidden="true"><?php buddynext_icon( 'messages-square' ); ?></div>
						<div class="bn-empty-title"><?php esc_html_e( 'No discussions yet.', 'buddynext' ); ?></div>
					</div>
				<?php endif; ?>
			</div>
			<?php endif; ?>

			<!-- Followers tab content -->
			<?php if ( $bn_pf_viewer > 0 ) : ?>
			<div class="bn-profile-tab-panel bn-pf-people-panel" id="<?php echo esc_attr( buddynext_nav_panel_id( 'followers' ) ); ?>" data-tab-panel="followers" data-wp-context='<?php echo esc_attr( $bn_pf_panel_ctx( 'followers' ) ); ?>' data-wp-bind--hidden="!state.isActiveTab" <?php echo 'followers' === $bn_pf_active ? '' : 'hidden'; ?>>
				<?php if ( ! empty( $bn_pending_follows ) ) : ?>
					<section class="bn-follow-requests" aria-label="<?php esc_attr_e( 'Pending follow requests', 'buddynext' ); ?>">
						<header class="bn-follow-requests__head">
							<h3 class="bn-follow-requests__title">
								<?php
								printf(
									/* translators: %d: number of pending follow requests */
									esc_html( _n( 'Pending request', 'Pending requests', count( $bn_pending_follows ), 'buddynext' ) ) . ' <span class="bn-follow-requests__count">%d</span>',
									(int) count( $bn_pending_follows )
								);
								?>
							</h3>
							<p class="bn-follow-requests__sub"><?php esc_html_e( 'Your account is private. Approve who can follow you.', 'buddynext' ); ?></p>
						</header>
						<ul class="bn-follow-requests__list" role="list">
							<?php
							foreach ( $bn_pending_follows as $bn_req_user ) :
								if ( ! $bn_req_user instanceof WP_User ) {
									continue;
								}
								$bn_req_id  = (int) $bn_req_user->ID;
								$bn_req_url = \BuddyNext\Core\PageRouter::profile_url( $bn_req_id );
								$bn_req_ctx = wp_json_encode(
									array(
										'followerId' => $bn_req_id,
										'targetName' => $bn_req_user->user_nicename,
										'hidden'     => false,
										'busy'       => false,
										'restUrl'    => rest_url( 'buddynext/v1' ),
										'nonce'      => wp_create_nonce( 'wp_rest' ),
									)
								);
								?>
								<li class="bn-follow-requests__row" data-wp-interactive="buddynext/follow-requests" data-wp-context='<?php echo esc_attr( (string) $bn_req_ctx ); ?>' data-wp-bind--hidden="state.rowHidden">
									<a href="<?php echo esc_url( $bn_req_url ); ?>" class="bn-follow-requests__avatar" aria-hidden="true" tabindex="-1">
										<img src="<?php echo esc_url( get_avatar_url( $bn_req_id, array( 'size' => 96 ) ) ); ?>" alt="" loading="lazy" />
									</a>
									<div class="bn-follow-requests__id">
										<a href="<?php echo esc_url( $bn_req_url ); ?>" class="bn-follow-requests__name"><?php echo esc_html( $bn_req_user->display_name ); ?></a>
										<span class="bn-follow-requests__handle">@<?php echo esc_html( $bn_req_user->user_nicename ); ?></span>
									</div>
									<div class="bn-follow-requests__actions">
										<button type="button" class="bn-btn" data-variant="ghost" data-size="sm" data-wp-on--click="actions.reject"><?php esc_html_e( 'Decline', 'buddynext' ); ?></button>
										<button type="button" class="bn-btn" data-variant="primary" data-size="sm" data-wp-on--click="actions.approve"><?php esc_html_e( 'Approve', 'buddynext' ); ?></button>
									</div>
								</li>
							<?php endforeach; ?>
						</ul>
					</section>
				<?php endif; ?>
				<?php if ( ! empty( $bn_followers ) ) : ?>
					<?php
					buddynext_get_template(
						'parts/member-grid.php',
						array(
							'members'   => $bn_followers,
							'viewer_id' => $bn_pf_viewer,
						)
					);
					?>
				<?php else : ?>
					<div class="bn-empty-state">
						<div class="bn-empty-icon" aria-hidden="true"><?php buddynext_icon( 'users' ); ?></div>
						<div class="bn-empty-title">
							<?php
							echo esc_html(
								$bn_pf_is_owner
									? __( 'No followers yet', 'buddynext' )
									: sprintf( /* translators: %s: member name */ __( '%s has no followers yet.', 'buddynext' ), $bn_pf_name )
							);
							?>
						</div>
					</div>
				<?php endif; ?>
			</div>

			<!-- Following tab content -->
			<div class="bn-profile-tab-panel bn-pf-people-panel" id="<?php echo esc_attr( buddynext_nav_panel_id( 'following' ) ); ?>" data-tab-panel="following" data-wp-context='<?php echo esc_attr( $bn_pf_panel_ctx( 'following' ) ); ?>' data-wp-bind--hidden="!state.isActiveTab" <?php echo 'following' === $bn_pf_active ? '' : 'hidden'; ?>>
				<?php if ( ! empty( $bn_following ) ) : ?>
					<?php
					buddynext_get_template(
						'parts/member-grid.php',
						array(
							'members'   => $bn_following,
							'viewer_id' => $bn_pf_viewer,
						)
					);
					?>
				<?php else : ?>
					<div class="bn-empty-state">
						<div class="bn-empty-icon" aria-hidden="true"><?php buddynext_icon( 'user-plus' ); ?></div>
						<div class="bn-empty-title">
							<?php
							echo esc_html(
								$bn_pf_is_owner
									? __( 'You are not following anyone yet', 'buddynext' )
									: sprintf( /* translators: %s: member name */ __( '%s is not following anyone yet.', 'buddynext' ), $bn_pf_name )
							);
							?>
						</div>
					</div>
				<?php endif; ?>
			</div>

			<!-- Connections tab content -->
			<div class="bn-profile-tab-panel bn-pf-people-panel" id="<?php echo esc_attr( buddynext_nav_panel_id( 'connections' ) ); ?>" data-tab-panel="connections" data-wp-context='<?php echo esc_attr( $bn_pf_panel_ctx( 'connections' ) ); ?>' data-wp-bind--hidden="!state.isActiveTab" <?php echo 'connections' === $bn_pf_active ? '' : 'hidden'; ?>>
				<?php if ( ! empty( $bn_pending_connections ) ) : ?>
					<section class="bn-follow-requests" aria-label="<?php esc_attr_e( 'Pending connection requests', 'buddynext' ); ?>">
						<header class="bn-follow-requests__head">
							<h3 class="bn-follow-requests__title">
								<?php
								printf(
									/* translators: %d: number of pending connection requests */
									esc_html( _n( 'Connection request', 'Connection requests', count( $bn_pending_connections ), 'buddynext' ) ) . ' <span class="bn-follow-requests__count">%d</span>',
									(int) count( $bn_pending_connections )
								);
								?>
							</h3>
							<p class="bn-follow-requests__sub"><?php esc_html_e( 'People who want to connect with you. Accept to connect.', 'buddynext' ); ?></p>
						</header>
						<ul class="bn-follow-requests__list" role="list">
							<?php
							foreach ( $bn_pending_connections as $bn_creq_user ) :
								if ( ! $bn_creq_user instanceof WP_User ) {
									continue;
								}
								$bn_creq_id  = (int) $bn_creq_user->ID;
								$bn_creq_url = \BuddyNext\Core\PageRouter::profile_url( $bn_creq_id );
								$bn_creq_ctx = wp_json_encode(
									array(
										'requesterId' => $bn_creq_id,
										'targetName'  => $bn_creq_user->user_nicename,
										'hidden'      => false,
										'busy'        => false,
										'restUrl'     => rest_url( 'buddynext/v1' ),
										'nonce'       => wp_create_nonce( 'wp_rest' ),
									)
								);
								?>
								<li class="bn-follow-requests__row" data-wp-interactive="buddynext/connection-requests" data-wp-context='<?php echo esc_attr( (string) $bn_creq_ctx ); ?>' data-wp-bind--hidden="state.rowHidden">
									<a href="<?php echo esc_url( $bn_creq_url ); ?>" class="bn-follow-requests__avatar" aria-hidden="true" tabindex="-1">
										<img src="<?php echo esc_url( get_avatar_url( $bn_creq_id, array( 'size' => 96 ) ) ); ?>" alt="" loading="lazy" />
									</a>
									<div class="bn-follow-requests__id">
										<a href="<?php echo esc_url( $bn_creq_url ); ?>" class="bn-follow-requests__name"><?php echo esc_html( $bn_creq_user->display_name ); ?></a>
										<span class="bn-follow-requests__handle">@<?php echo esc_html( $bn_creq_user->user_nicename ); ?></span>
									</div>
									<div class="bn-follow-requests__actions">
										<button type="button" class="bn-btn" data-variant="ghost" data-size="sm" data-wp-on--click="actions.decline"><?php esc_html_e( 'Decline', 'buddynext' ); ?></button>
										<button type="button" class="bn-btn" data-variant="primary" data-size="sm" data-wp-on--click="actions.accept"><?php esc_html_e( 'Accept', 'buddynext' ); ?></button>
									</div>
								</li>
							<?php endforeach; ?>
						</ul>
					</section>
				<?php endif; ?>
				<?php if ( ! empty( $bn_connections ) ) : ?>
					<?php
					buddynext_get_template(
						'parts/member-grid.php',
						array(
							'members'   => $bn_connections,
							'viewer_id' => $bn_pf_viewer,
						)
					);
					?>
				<?php else : ?>
					<div class="bn-empty-state">
						<div class="bn-empty-icon" aria-hidden="true"><?php buddynext_icon( 'users' ); ?></div>
						<div class="bn-empty-title">
							<?php
							echo esc_html(
								$bn_pf_is_owner
									? __( 'No connections yet', 'buddynext' )
									: sprintf( /* translators: %s: member name */ __( '%s has no connections yet.', 'buddynext' ), $bn_pf_name )
							);
							?>
						</div>
					</div>
				<?php endif; ?>
			</div>
			<?php endif; ?>

			<?php if ( $bn_pf_is_owner ) : ?>
			<div class="bn-pf-tab-pane<?php echo 'messages' === $bn_pf_active ? ' is-active' : ''; ?>" data-tab-panel="messages" role="tabpanel" style="<?php echo 'messages' === $bn_pf_active ? '' : 'display:none;'; ?>"<?php echo 'messages' === $bn_pf_active ? '' : ' hidden'; ?>>
				<style>
					.pt-inbox-wrap {
						width: 100%;
						max-width: 100%;
						display: flex;
						flex-direction: column;
						gap: 14px;
					}
					.pt-inbox-toolbar {
						display: flex;
						flex-wrap: wrap;
						align-items: center;
						justify-content: space-between;
						gap: 10px;
						padding: 12px 16px;
						background: #ffffff;
						border: 1px solid #e2e8f0;
						border-radius: 14px;
					}
					.pt-inbox-title-row {
						display: flex;
						align-items: center;
						gap: 8px;
						font-size: 15px;
						font-weight: 700;
						color: #0f172a;
					}
					.pt-inbox-count {
						display: inline-flex;
						align-items: center;
						justify-content: center;
						min-width: 22px;
						height: 22px;
						padding: 0 7px;
						border-radius: 999px;
						background: #eff6ff;
						color: #1d4ed8;
						font-size: 12px;
						font-weight: 700;
					}
					.pt-inbox-filters {
						display: flex;
						flex-wrap: wrap;
						gap: 6px;
					}
					.pt-inbox-filter-btn {
						padding: 5px 12px;
						border-radius: 999px;
						border: 1px solid #e2e8f0 !important;
						background: #f8fafc !important;
						color: #475569 !important;
						font-size: 12px;
						font-weight: 600;
						cursor: pointer;
						transition: all 0.15s ease;
					}
					.pt-inbox-filter-btn:hover {
						background: #f1f5f9 !important;
						color: #0f172a !important;
					}
					.pt-inbox-filter-btn.is-active {
						background: #012068 !important;
						border-color: #012068 !important;
						color: #ffffff !important;
					}
					#pt-profile-inbox-list {
						display: flex;
						flex-direction: column;
						gap: 12px;
					}
					.pt-msg-card {
						padding: 16px 18px !important;
						border: 1px solid #e2e8f0 !important;
						border-radius: 14px !important;
						background: #ffffff !important;
						box-shadow: 0 2px 8px rgba(15, 23, 42, 0.03);
						transition: border-color 0.15s ease, box-shadow 0.15s ease;
					}
					.pt-msg-card:hover {
						border-color: #cbd5e1 !important;
						box-shadow: 0 6px 18px rgba(15, 23, 42, 0.06);
					}
					.pt-msg-header {
						display: flex;
						justify-content: space-between;
						align-items: flex-start;
						gap: 12px;
						margin-bottom: 12px;
					}
					.pt-msg-sender-wrap {
						display: flex;
						align-items: center;
						gap: 11px;
						min-width: 0;
					}
					.pt-msg-avatar {
						width: 38px;
						height: 38px;
						border-radius: 50%;
						color: #ffffff;
						font-size: 13px;
						font-weight: 700;
						display: inline-flex;
						align-items: center;
						justify-content: center;
						flex-shrink: 0;
						letter-spacing: 0.03em;
					}
					.pt-msg-sender-info {
						min-width: 0;
					}
					.pt-msg-sender-name {
						font-size: 14.5px;
						font-weight: 700;
						color: #0f172a;
						line-height: 1.25;
					}
					.pt-msg-place-pill {
						display: inline-flex;
						align-items: center;
						gap: 4px;
						margin-top: 3px;
						padding: 2px 8px;
						border-radius: 999px;
						background: #fef2f2;
						color: #dc2626;
						font-size: 11.5px;
						font-weight: 600;
					}
					.pt-msg-right-meta {
						display: flex;
						flex-direction: column;
						align-items: flex-end;
						gap: 4px;
						flex-shrink: 0;
					}
					.pt-msg-time {
						font-size: 11.5px;
						color: #64748b;
					}
					.pt-msg-status-pill {
						display: inline-flex;
						align-items: center;
						gap: 4px;
						padding: 2px 9px;
						border-radius: 999px;
						font-size: 11px;
						font-weight: 700;
					}
					.pt-msg-status-pill.is-replied {
						background: #ecfdf5;
						color: #059669;
					}
					.pt-msg-status-pill.is-pending {
						background: #eff6ff;
						color: #2563eb;
					}
					.pt-msg-status-pill.is-locked {
						background: #f1f5f9;
						color: #64748b;
					}
					.pt-msg-thread {
						display: flex;
						flex-direction: column;
						gap: 10px;
					}
					.pt-msg-body-box {
						background: #f8fafc;
						border: 1px solid #e2e8f0;
						border-radius: 12px;
						padding: 11px 14px;
						max-width: 88%;
					}
					.pt-msg-bubble-meta {
						display: flex;
						align-items: center;
						justify-content: space-between;
						gap: 10px;
						font-size: 11.5px;
						font-weight: 700;
						color: #012068;
						margin-bottom: 4px;
					}
					.pt-msg-bubble-meta span:last-child {
						font-weight: 500;
						color: #64748b;
					}
					.pt-msg-subject {
						font-size: 13px;
						font-weight: 700;
						color: #1e293b;
						margin-bottom: 4px;
					}
					.pt-msg-text {
						font-size: 13.5px;
						color: #334155;
						line-height: 1.55;
						white-space: pre-line;
					}
					.pt-msg-reply-bubble {
						align-self: flex-end;
						width: min(88%, 100%);
						margin-left: auto;
						padding: 10px 14px;
						background: #f0fdf4;
						border: 1px solid #bbf7d0;
						border-right: 3px solid #16a34a;
						border-radius: 12px;
					}
					.pt-msg-reply-head {
						display: flex;
						align-items: center;
						justify-content: space-between;
						gap: 8px;
						font-size: 11.5px;
						font-weight: 700;
						color: #15803d;
						margin-bottom: 4px;
					}
					.pt-msg-reply-text {
						font-size: 13px;
						color: #166534;
						line-height: 1.5;
						white-space: pre-line;
					}
					.pt-msg-actions {
						margin-top: 10px;
						display: flex;
						align-items: center;
						justify-content: flex-end;
						gap: 8px;
					}
					.pt-msg-reply-toggle {
						display: inline-flex;
						align-items: center;
						gap: 6px;
						background: #eff6ff !important;
						border: 1px solid #bfdbfe !important;
						color: #1d4ed8 !important;
						padding: 6px 14px;
						border-radius: 8px;
						font-size: 12.5px;
						font-weight: 600;
						cursor: pointer;
						transition: background 0.15s ease;
					}
					.pt-msg-reply-toggle:hover {
						background: #dbeafe !important;
					}
					.pt-msg-locked-box {
						position: relative;
						padding: 11px 14px;
						border-radius: 12px;
						background: #f8fafc;
						border: 1px dashed #cbd5e1;
						max-width: 88%;
					}
					.pt-msg-half-text {
						font-size: 13.5px;
						color: #334155;
						line-height: 1.55;
						white-space: pre-line;
						word-break: break-word;
					}
					.pt-msg-locked-blur {
						filter: blur(4.5px);
						-webkit-filter: blur(4.5px);
						user-select: none;
						pointer-events: none;
						color: #64748b;
						font-size: 13.5px;
						opacity: 0.85;
					}
					.pt-msg-locked-cta {
						margin-top: 8px;
						padding-top: 8px;
						border-top: 1px dashed #e2e8f0;
						display: flex;
						align-items: center;
						justify-content: space-between;
						gap: 10px;
						flex-wrap: wrap;
						font-size: 12.5px;
						font-weight: 600;
						color: #475569;
					}
					.pt-msg-item-actions {
						margin-top: 6px;
						display: flex;
						justify-content: flex-end;
					}
					.pt-msg-item-reply-btn {
						display: inline-flex;
						align-items: center;
						gap: 5px;
						background: #eff6ff !important;
						border: 1px solid #bfdbfe !important;
						color: #1d4ed8 !important;
						padding: 4px 11px;
						border-radius: 7px;
						font-size: 12px;
						font-weight: 600;
						cursor: pointer;
						transition: background 0.15s ease;
					}
					.pt-msg-item-reply-btn:hover {
						background: #dbeafe !important;
					}
					.pt-msg-upgrade-btn {
						background: linear-gradient(135deg, #ef4444, #dc2626);
						color: #ffffff !important;
						padding: 5px 12px;
						border-radius: 8px;
						font-size: 12px;
						font-weight: 700;
						text-decoration: none !important;
						box-shadow: 0 2px 6px rgba(220, 38, 38, 0.25);
						white-space: nowrap;
					}
					@media (max-width: 767px) {
						.pt-inbox-toolbar {
							flex-direction: column;
							align-items: stretch;
							padding: 12px;
						}
						.pt-inbox-filters {
							width: 100%;
						}
						.pt-inbox-filter-btn {
							flex: 1 1 0;
							text-align: center;
						}
						.pt-msg-card {
							padding: 13px 14px !important;
						}
						.pt-msg-header {
							flex-wrap: wrap;
						}
						.pt-msg-right-meta {
							flex-direction: row;
							align-items: center;
							justify-content: space-between;
							width: 100%;
							padding-top: 6px;
							border-top: 1px solid #f1f5f9;
						}
						.pt-msg-body-box,
						.pt-msg-locked-box,
						.pt-msg-reply-bubble {
							max-width: 100%;
							width: 100%;
							box-sizing: border-box;
						}
						.pt-msg-locked-cta {
							flex-direction: column;
							align-items: stretch;
						}
						.pt-msg-upgrade-btn {
							text-align: center;
						}
					}
				</style>
				<div class="pt-inbox-wrap">
					<div class="pt-inbox-toolbar">
						<div class="pt-inbox-title-row">
							<span><?php esc_html_e( 'Inbox Messages', 'buddynext' ); ?></span>
							<span class="pt-inbox-count" id="pt-inbox-total-count">0</span>
						</div>
						<div class="pt-inbox-filters" role="group" aria-label="Filter messages">
							<button type="button" class="pt-inbox-filter-btn is-active" data-filter="all">Tất cả</button>
							<button type="button" class="pt-inbox-filter-btn" data-filter="pending">Chờ phản hồi</button>
							<button type="button" class="pt-inbox-filter-btn" data-filter="replied">Đã trả lời</button>
						</div>
					</div>
					<div id="pt-profile-inbox-list">
				<?php
				if ( function_exists( 'pt_get_place_inbox_for_viewer' ) ) {
					$pt_inbox_data = pt_get_place_inbox_for_viewer( $bn_pf_uid );
				} else {
					$pt_raw        = get_user_meta( $bn_pf_uid, 'pt_place_inbox_messages', true );
					$pt_inbox_data = array( 'messages' => is_array( $pt_raw ) ? $pt_raw : array(), 'is_paid' => true, 'upgrade_url' => '' );
				}
				$pt_inbox       = $pt_inbox_data['messages'];
				$pt_upgrade_url = (string) $pt_inbox_data['upgrade_url'];
				if ( ! empty( $pt_inbox ) ) :
					foreach ( $pt_inbox as $pt_msg ) :
						$pt_locked   = ! empty( $pt_msg['locked'] );
						$pt_replied  = ! empty( $pt_msg['replied'] ) && ! empty( $pt_msg['reply_text'] );
						$pt_sname    = (string) ( $pt_msg['sender_name'] ?? 'User' );
						$pt_words    = preg_split( '/\s+/', trim( $pt_sname ) );
						$pt_initials = ! empty( $pt_words[0] ) ? mb_strtoupper( mb_substr( $pt_words[0], 0, 1 ) ) : 'U';
						if ( is_array( $pt_words ) && count( $pt_words ) > 1 ) {
							$pt_initials .= mb_strtoupper( mb_substr( end( $pt_words ), 0, 1 ) );
						}
						$pt_visible_msg = (string) ( $pt_msg['visible_message'] ?? $pt_msg['message'] ?? '' );
						$pt_blur_mask   = (string) ( $pt_msg['blurred_mask'] ?? '█████ ████ █████ ████' );
				?>
						<div class="bn-card pt-msg-card" data-msg-id="<?php echo esc_attr( (string) ( $pt_msg['id'] ?? '' ) ); ?>" data-status="<?php echo esc_attr( $pt_replied ? 'replied' : 'pending' ); ?>">
							<div class="pt-msg-header">
								<div class="pt-msg-sender-wrap">
									<span class="pt-msg-avatar" style="background:linear-gradient(135deg,#012068,#2563eb);"><?php echo esc_html( $pt_initials ); ?></span>
									<div class="pt-msg-sender-info">
										<div class="pt-msg-sender-name"><?php echo esc_html( $pt_sname ); ?></div>
										<?php if ( ! empty( $pt_msg['place_name'] ) ) : ?>
											<span class="pt-msg-place-pill">📍 <?php echo esc_html( (string) $pt_msg['place_name'] ); ?></span>
										<?php endif; ?>
									</div>
								</div>
								<div class="pt-msg-right-meta">
									<?php if ( $pt_replied ) : ?>
										<span class="pt-msg-status-pill is-replied">✓ Đã trả lời</span>
									<?php else : ?>
										<span class="pt-msg-status-pill is-pending">● Chờ phản hồi</span>
									<?php endif; ?>
									<span class="pt-msg-time"><?php echo esc_html( (string) ( $pt_msg['created_at'] ?? '' ) ); ?></span>
								</div>
							</div>
							<?php if ( $pt_locked ) : ?>
								<div class="pt-msg-locked-box">
									<div class="pt-msg-bubble-meta">
										<span><?php echo esc_html( $pt_sname ); ?></span>
										<span><?php echo esc_html( (string) ( $pt_msg['created_at'] ?? '' ) ); ?></span>
									</div>
									<?php if ( ! empty( $pt_msg['subject'] ) ) : ?>
										<div class="pt-msg-subject"><?php echo esc_html( (string) $pt_msg['subject'] ); ?></div>
									<?php endif; ?>
									<div class="pt-msg-half-text"><?php echo esc_html( $pt_visible_msg ); ?> <span class="pt-msg-locked-blur"><?php echo esc_html( $pt_blur_mask ); ?></span></div>
									<div class="pt-msg-locked-cta">
										<span>🔒 Nâng cấp gói PMP Pro trả phí để đọc toàn bộ tin nhắn này</span>
										<?php if ( $pt_upgrade_url ) : ?>
											<a href="<?php echo esc_url( $pt_upgrade_url ); ?>" class="pt-msg-upgrade-btn">Nâng cấp</a>
										<?php endif; ?>
									</div>
								</div>
							<?php else : ?>
								<div class="pt-msg-body-box">
									<?php if ( ! empty( $pt_msg['subject'] ) ) : ?>
										<div class="pt-msg-subject"><?php echo esc_html( (string) $pt_msg['subject'] ); ?></div>
									<?php endif; ?>
									<div class="pt-msg-text"><?php echo esc_html( (string) ( $pt_msg['message'] ?? '' ) ); ?></div>
								</div>
							<?php endif; ?>
							<?php if ( $pt_replied ) : ?>
								<div class="pt-msg-reply-bubble">
									<div class="pt-msg-reply-head">
										<span>✓ Bạn đã trả lời</span>
										<span><?php echo esc_html( (string) ( $pt_msg['replied_at'] ?? '' ) ); ?></span>
									</div>
									<div class="pt-msg-reply-text"><?php echo esc_html( (string) $pt_msg['reply_text'] ); ?></div>
								</div>
							<?php endif; ?>
						</div>
				<?php
					endforeach;
				else :
				?>
					<div class="bn-empty-state">
						<div class="bn-empty-title"><?php esc_html_e( 'No messages received yet', 'buddynext' ); ?></div>
					</div>
				<?php endif; ?>
					</div>
				</div>
				<script>
				(function () {
					const listEl = document.getElementById('pt-profile-inbox-list');
					const paneEl = listEl ? listEl.closest('[data-tab-panel="messages"]') : null;
					const countEl = document.getElementById('pt-inbox-total-count');
					if (!listEl || !paneEl) return;
					const ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
					const esc = (s) => String(s || '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
					const emojis = ['😀','😂','😍','🥰','👍','❤️','🙏','🎉','🔥','👏','😢','😮'];
					const avatarPalette = [
						'linear-gradient(135deg,#012068,#2563eb)',
						'linear-gradient(135deg,#0f766e,#14b8a6)',
						'linear-gradient(135deg,#7c3aed,#a855f7)',
						'linear-gradient(135deg,#b45309,#f59e0b)',
						'linear-gradient(135deg,#be123c,#f43f5e)'
					];
					let lastSig = '';
					let activeReplyId = '';
					let currentFilter = 'all';

					function getAvatarInfo(name) {
						const clean = String(name || 'User').trim();
						const parts = clean.split(/\s+/);
						let init = parts[0] ? parts[0].charAt(0).toUpperCase() : 'U';
						if (parts.length > 1) init += parts[parts.length - 1].charAt(0).toUpperCase();
						let hash = 0;
						for (let i = 0; i < clean.length; i++) hash = ((hash << 5) - hash) + clean.charCodeAt(i);
						const bg = avatarPalette[Math.abs(hash) % avatarPalette.length];
						return { init, bg };
					}

					function applyFilter() {
						const cards = listEl.querySelectorAll('.pt-msg-card');
						cards.forEach((card) => {
							const st = card.getAttribute('data-status') || 'pending';
							const show = currentFilter === 'all' || currentFilter === st;
							card.style.display = show ? '' : 'none';
						});
					}

					paneEl.querySelectorAll('.pt-inbox-filter-btn').forEach((btn) => {
						btn.addEventListener('click', () => {
							paneEl.querySelectorAll('.pt-inbox-filter-btn').forEach((b) => b.classList.remove('is-active'));
							btn.classList.add('is-active');
							currentFilter = btn.getAttribute('data-filter') || 'all';
							applyFilter();
						});
					});

					function groupMessagesBySender(msgs) {
						const groupsMap = new Map();
						msgs.forEach((m) => {
							const sid = parseInt(m.sender_id || 0, 10);
							const sname = String(m.sender_name || 'User').trim();
							const key = sid > 0 ? ('u_' + sid) : ('n_' + sname.toLowerCase());
							if (!groupsMap.has(key)) {
								groupsMap.set(key, {
									key,
									sender_name: sname || 'User',
									places: [],
									messages: [],
									latest_at: m.created_at || '',
								});
							}
							const grp = groupsMap.get(key);
							grp.messages.push(m);
							if (m.place_name && grp.places.indexOf(m.place_name) === -1) {
								grp.places.push(m.place_name);
							}
						});

						return Array.from(groupsMap.values()).map((grp) => {
							// msgs arrives newest-first; reverse inside group for chronological chat flow (oldest -> newest)
							grp.messages.reverse();
							const latestMsg = grp.messages.length ? grp.messages[grp.messages.length - 1] : null;
							grp.replyTargetId = latestMsg ? (latestMsg.id || '') : '';
							grp.isReplied = !!(latestMsg && latestMsg.replied && latestMsg.reply_text);
							return grp;
						});
					}

					function splitHalfPreview(m) {
						if (typeof m.visible_message === 'string') {
							return {
								visible: m.visible_message,
								blurred: m.blurred_mask || '█████ ████ █████ ████'
							};
						}
						const raw = String(m.message || '');
						const chars = Array.from(raw);
						const half = Math.ceil(chars.length / 2);
						return {
							visible: chars.slice(0, half).join(''),
							blurred: chars.slice(half).join('') || '█████ ████ █████'
						};
					}

					async function refreshInbox(force) {
						try {
							if (!force && activeReplyId) return;
							const res = await fetch(ajaxUrl + '?action=pt_get_place_inbox_messages', { credentials: 'same-origin' });
							const json = await res.json();
							if (!json || !json.success || !json.data || !Array.isArray(json.data.messages)) return;
							const msgs = json.data.messages;
							const isPaid = !!json.data.is_paid;
							const upgradeUrl = json.data.upgrade_url || '';
							const sig = msgs.map((m) => (m.id || '') + (m.replied ? '1' : '0') + (m.locked ? 'L' : 'U')).join('|') + ':' + (isPaid ? 1 : 0);
							if (!force && sig === lastSig) return;
							lastSig = sig;
							if (!msgs.length) {
								if (countEl) countEl.textContent = '0';
								listEl.innerHTML = '<div class="bn-empty-state"><div class="bn-empty-title">No messages received yet</div></div>';
								return;
							}
							const groups = groupMessagesBySender(msgs);
							if (countEl) countEl.textContent = String(groups.length);

							const emojiButtonsHtml = emojis.map((em) =>
								'<button type="button" class="pt-msg-emoji-item" data-emoji="' + em + '" style="background:none;border:none;font-size:18px;cursor:pointer;padding:2px 4px;border-radius:4px;">' + em + '</button>'
							).join('');

							const buildReplyBoxHtml = (targetMsgId) => (
								'<div class="pt-msg-reply-box" data-reply-for="' + esc(targetMsgId) + '" style="display:none;margin-top:8px;padding:12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;">' +
									'<textarea class="pt-msg-reply-input" rows="2" placeholder="Nhập nội dung trả lời..." style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;font-size:13px;resize:vertical;box-sizing:border-box;"></textarea>' +
									'<div class="pt-msg-emoji-bar" style="display:none;flex-wrap:wrap;gap:4px;margin-top:6px;padding:6px;background:#fff;border:1px solid #e2e8f0;border-radius:6px;">' + emojiButtonsHtml + '</div>' +
									'<div style="display:flex;justify-content:space-between;align-items:center;margin-top:8px;">' +
										'<button type="button" class="pt-msg-emoji-toggle" title="Chèn emoji" style="background:#fff;border:1px solid #cbd5e1;border-radius:6px;padding:4px 10px;font-size:13px;cursor:pointer;">😊 Emoji</button>' +
										'<div style="display:flex;gap:6px;">' +
											'<button type="button" class="pt-msg-reply-cancel" style="background:#fff;border:1px solid #cbd5e1;color:#475569;padding:5px 12px;border-radius:6px;font-size:12px;cursor:pointer;">Hủy</button>' +
											'<button type="button" class="pt-msg-reply-send" data-target-id="' + esc(targetMsgId) + '" style="background:#012068;border:none;color:#fff;padding:5px 14px;border-radius:6px;font-size:12px;font-weight:600;cursor:pointer;">Gửi trả lời</button>' +
										'</div>' +
									'</div>' +
								'</div>'
							);

							listEl.innerHTML = groups.map((grp) => {
								const av = getAvatarInfo(grp.sender_name);
								const statusKey = grp.isReplied ? 'replied' : 'pending';
								const statusBadge = grp.isReplied
									? '<span class="pt-msg-status-pill is-replied">✓ Đã trả lời</span>'
									: '<span class="pt-msg-status-pill is-pending">● Chờ phản hồi</span>';
								const placesHtml = grp.places.map((p) => '<span class="pt-msg-place-pill">📍 ' + esc(p) + '</span>').join(' ');

								const threadHtml = grp.messages.map((m) => {
									const msgId = m.id || '';
									const isMsgReplied = !!(m.replied && m.reply_text);
									let bodyHtml = '';

									if (m.locked) {
										const parts = splitHalfPreview(m);
										bodyHtml =
											'<div class="pt-msg-locked-box">' +
												'<div class="pt-msg-bubble-meta">' +
													'<span>' + esc(grp.sender_name) + '</span>' +
													'<span>' + esc(m.created_at || '') + '</span>' +
												'</div>' +
												(m.subject ? '<div class="pt-msg-subject">' + esc(m.subject) + '</div>' : '') +
												'<div class="pt-msg-half-text">' +
													esc(parts.visible) +
													(parts.visible ? ' ' : '') +
													'<span class="pt-msg-locked-blur">' + esc(parts.blurred) + '</span>' +
												'</div>' +
												'<div class="pt-msg-locked-cta">' +
													'<span>🔒 Nâng cấp gói PMP Pro trả phí để đọc toàn bộ tin nhắn này</span>' +
													(upgradeUrl ? '<a href="' + esc(upgradeUrl) + '" class="pt-msg-upgrade-btn">Nâng cấp</a>' : '') +
												'</div>' +
												(msgId ? (
													'<div class="pt-msg-item-actions">' +
														'<button type="button" class="pt-msg-item-reply-btn pt-msg-reply-toggle" data-target-id="' + esc(msgId) + '">↩ Trả lời</button>' +
													'</div>'
												) : '') +
											'</div>';
									} else {
										bodyHtml =
											'<div class="pt-msg-body-box">' +
												'<div class="pt-msg-bubble-meta">' +
													'<span>' + esc(grp.sender_name) + '</span>' +
													'<span>' + esc(m.created_at || '') + '</span>' +
												'</div>' +
												(m.subject ? '<div class="pt-msg-subject">' + esc(m.subject) + '</div>' : '') +
												'<div class="pt-msg-text">' + esc(m.message || '') + '</div>' +
												(msgId ? (
													'<div class="pt-msg-item-actions">' +
														'<button type="button" class="pt-msg-item-reply-btn pt-msg-reply-toggle" data-target-id="' + esc(msgId) + '">↩ Trả lời</button>' +
													'</div>'
												) : '') +
											'</div>';
									}

									const replyBubbleHtml = isMsgReplied ? (
										'<div class="pt-msg-reply-bubble">' +
											'<div class="pt-msg-reply-head">' +
												'<span>✓ Bạn</span>' +
												'<span>' + esc(m.replied_at || '') + '</span>' +
											'</div>' +
											'<div class="pt-msg-reply-text">' + esc(m.reply_text) + '</div>' +
										'</div>'
									) : '';

									return (
										'<div class="pt-msg-item-wrap" data-item-id="' + esc(msgId) + '">' +
											bodyHtml +
											(msgId ? buildReplyBoxHtml(msgId) : '') +
											replyBubbleHtml +
										'</div>'
									);
								}).join('');

								return (
									'<div class="bn-card pt-msg-card" data-msg-id="' + esc(grp.replyTargetId) + '" data-status="' + statusKey + '">' +
										'<div class="pt-msg-header">' +
											'<div class="pt-msg-sender-wrap">' +
												'<span class="pt-msg-avatar" style="background:' + av.bg + ';">' + esc(av.init) + '</span>' +
												'<div class="pt-msg-sender-info">' +
													'<div class="pt-msg-sender-name">' + esc(grp.sender_name) + ' <span style="font-size:11.5px;font-weight:600;color:#64748b;">(' + grp.messages.length + ')</span></div>' +
													(placesHtml ? '<div style="display:flex;flex-wrap:wrap;gap:4px;">' + placesHtml + '</div>' : '') +
												'</div>' +
											'</div>' +
											'<div class="pt-msg-right-meta">' +
												statusBadge +
												'<span class="pt-msg-time">' + esc(grp.latest_at || '') + '</span>' +
											'</div>' +
										'</div>' +
										'<div class="pt-msg-thread">' + threadHtml + '</div>' +
									'</div>'
								);
							}).join('');
							applyFilter();
						} catch (e) {}
					}

					listEl.addEventListener('click', async (e) => {
						const toggleBtn = e.target.closest('.pt-msg-reply-toggle');
						if (toggleBtn) {
							const itemWrap = toggleBtn.closest('.pt-msg-item-wrap') || toggleBtn.closest('.pt-msg-card');
							if (!itemWrap) return;
							const targetId = toggleBtn.getAttribute('data-target-id') || itemWrap.getAttribute('data-item-id') || itemWrap.getAttribute('data-msg-id') || '';
							const box = itemWrap.querySelector('.pt-msg-reply-box');
							const input = box ? box.querySelector('.pt-msg-reply-input') : null;
							const isOpen = box && box.style.display !== 'none';
							listEl.querySelectorAll('.pt-msg-reply-box').forEach((b) => { b.style.display = 'none'; });
							if (!isOpen && box) {
								box.style.display = 'block';
								activeReplyId = targetId;
								if (input) input.focus();
							} else {
								activeReplyId = '';
							}
							return;
						}

						const replyBox = e.target.closest('.pt-msg-reply-box');
						if (!replyBox) return;
						const input = replyBox.querySelector('.pt-msg-reply-input');
						const emojiBar = replyBox.querySelector('.pt-msg-emoji-bar');

						if (e.target.closest('.pt-msg-reply-cancel')) {
							replyBox.style.display = 'none';
							activeReplyId = '';
							return;
						}

						if (e.target.closest('.pt-msg-emoji-toggle')) {
							if (emojiBar) {
								emojiBar.style.display = emojiBar.style.display === 'none' ? 'flex' : 'none';
							}
							return;
						}

						const emojiBtn = e.target.closest('.pt-msg-emoji-item');
						if (emojiBtn && input) {
							const em = emojiBtn.getAttribute('data-emoji') || '';
							const start = input.selectionStart || input.value.length;
							const end = input.selectionEnd || input.value.length;
							input.value = input.value.slice(0, start) + em + input.value.slice(end);
							input.focus();
							input.selectionStart = input.selectionEnd = start + em.length;
							return;
						}

						const sendBtn = e.target.closest('.pt-msg-reply-send');
						if (sendBtn && input) {
							const msgId = sendBtn.getAttribute('data-target-id') || replyBox.getAttribute('data-reply-for') || activeReplyId || '';
							const text = (input.value || '').trim();
							if (!text) {
								alert('Vui lòng nhập nội dung trả lời.');
								return;
							}
							sendBtn.disabled = true;
							sendBtn.textContent = 'Đang gửi...';
							try {
								const fd = new FormData();
								fd.append('action', 'pt_reply_place_inbox_message');
								fd.append('message_id', msgId);
								fd.append('reply_text', text);
								const res = await fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd });
								const json = await res.json();
								if (json && json.success) {
									activeReplyId = '';
									replyBox.style.display = 'none';
									await refreshInbox(true);
								} else {
									alert((json && json.data && json.data.message) || 'Không thể gửi trả lời.');
								}
							} catch (err) {
								alert('Lỗi kết nối, vui lòng thử lại.');
							} finally {
								sendBtn.disabled = false;
								sendBtn.textContent = 'Gửi trả lời';
							}
						}
					});

					refreshInbox(true);
					document.addEventListener('click', (e) => {
						const tabBtn = e.target.closest('[data-tab]');
						if (!tabBtn) return;
						const targetTab = tabBtn.getAttribute('data-tab');
						if (targetTab === 'messages') {
							paneEl.style.display = 'block';
							paneEl.removeAttribute('hidden');
							paneEl.classList.add('is-active');
							setTimeout(refreshInbox, 80);
						} else {
							paneEl.style.display = 'none';
							paneEl.setAttribute('hidden', '');
							paneEl.classList.remove('is-active');
						}
					});
					setInterval(() => {
						if (document.visibilityState === 'hidden' || paneEl.hasAttribute('hidden')) return;
						refreshInbox();
					}, 3000);
				})();
				</script>
			</div>
			<?php endif; ?>

		</div><!-- /.bn-pf-tab-content -->
<?php
do_action( 'buddynext_part_profile_tab_panel_after', $args );
