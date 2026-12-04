<?php
/**
 * Template: Levels
 * Version: 3.1
 *
 * En-Ishi Custom Levels Template with distinct icon per membership level.
 *
 * @version 3.1
 * @package buddyx-child
 */
defined('ABSPATH') || exit;

global $wpdb, $pmpro_msg, $pmpro_msgt, $current_user;

$pmpro_levels = pmpro_sort_levels_by_order(pmpro_getAllLevels(false, true));
$pmpro_levels = apply_filters('pmpro_levels_array', $pmpro_levels);

$level_groups = pmpro_get_level_groups_in_order();
?>
<div class="<?php echo esc_attr(pmpro_get_element_class('pmpro')); ?>">
	<?php if ($pmpro_msg) : ?>
		<div class="<?php echo esc_attr(pmpro_get_element_class('pmpro_message ' . $pmpro_msgt, $pmpro_msgt)); ?>"><?php echo wp_kses_post($pmpro_msg); ?></div>
	<?php endif; ?>
	<section id="pmpro_levels" class="<?php echo esc_attr(pmpro_get_element_class('pmpro_section', 'pmpro_levels')); ?>">
		<div class="<?php echo esc_attr(pmpro_get_element_class('pmpro_section_content')); ?>">
			<?php
			foreach ($level_groups as $level_group) {
				$levels_in_group = pmpro_get_level_ids_for_group($level_group->id);

				$levels_to_show_for_group = [];
				foreach ($pmpro_levels as $level) {
					if (in_array($level->id, $levels_in_group, true)) {
						$levels_to_show_for_group[] = $level;
					}
				}

				if (empty($levels_to_show_for_group)) {
					continue;
				}
				?>
				<div id="pmpro_level_group-<?php echo esc_attr($level_group->id); ?>" class="<?php echo esc_attr(pmpro_get_element_class('pmpro_card pmpro_level_group', 'pmpro_level_group-' . esc_attr($level_group->id))); ?>">
					<?php if (count($level_groups) > 1) : ?>
						<h2 class="<?php echo esc_attr(pmpro_get_element_class('pmpro_card_title pmpro_font-large')); ?>"><?php echo esc_html($level_group->name); ?></h2>
					<?php endif; ?>
					<div class="<?php echo esc_attr(pmpro_get_element_class('pmpro_card_content')); ?>">
						<?php if (count($level_groups) > 1) : ?>
							<?php if (!empty($level_group->allow_multiple_selections)) : ?>
								<p><?php esc_html_e('You may select multiple levels from this group.', 'paid-memberships-pro'); ?></p>
							<?php else : ?>
								<p><?php esc_html_e('You may select only one level from this group.', 'paid-memberships-pro'); ?></p>
							<?php endif; ?>
							<div class="<?php echo esc_attr(pmpro_get_element_class('pmpro_spacer')); ?>"></div>
						<?php endif; ?>
						<table class="<?php echo esc_attr(pmpro_get_element_class('pmpro_table pmpro_levels_table', 'pmpro_levels_table')); ?>">
							<thead>
								<tr>
									<th><?php esc_html_e('Level', 'paid-memberships-pro'); ?></th>
									<th><?php esc_html_e('Price', 'paid-memberships-pro'); ?></th>
									<th><span class="screen-reader-text"><?php esc_html_e('Action', 'paid-memberships-pro'); ?></span></th>
								</tr>
							</thead>
							<tbody>
								<?php
								foreach ($levels_to_show_for_group as $level) {
									$user_level = pmpro_getSpecificMembershipLevelForUser($current_user->ID, $level->id);
									$has_level  = !empty($user_level);

									$element_classes   = ['pmpro_level'];
									if ($has_level) {
										$element_classes[] = 'pmpro_level-current';
									}
									$element_class = implode(' ', array_unique($element_classes));

									$level_icon = function_exists('enishi_get_membership_level_icon_data')
										? enishi_get_membership_level_icon_data((string) $level->name, (int) $level->id)
										: null;
									?>
									<tr id="pmpro_level-<?php echo esc_attr($level->id); ?>" class="<?php echo esc_attr(pmpro_get_element_class($element_class, 'pmpro_level-' . esc_attr($level->id))); ?>">
										<th data-title="<?php esc_attr_e('Level', 'paid-memberships-pro'); ?>">
											<div class="pt-pmpro-level-name-wrap">
												<?php if ($level_icon) : ?>
													<span
														class="pt-pmpro-level-ico is-level-<?php echo esc_attr($level_icon['key']); ?>"
														style="--pt-plan-ico-bg:<?php echo esc_attr($level_icon['ico_bg']); ?>;--pt-plan-ico-fg:<?php echo esc_attr($level_icon['ico_fg']); ?>;"
														aria-hidden="true"
													>
														<?php
														// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
														echo $level_icon['svg'];
														?>
													</span>
												<?php endif; ?>
												<span><?php echo esc_html($level->name); ?></span>
											</div>
										</th>
										<td data-title="<?php esc_attr_e('Price', 'paid-memberships-pro'); ?>">
											<?php
											$cost_text = pmpro_getLevelCost($level, true, true);
											if (!empty($cost_text)) :
												?>
												<p class="<?php echo esc_attr(pmpro_get_element_class('pmpro_level-price')); ?>"><?php echo wp_kses_post($cost_text); ?></p>
											<?php endif; ?>
											<?php
											$expiration_text = pmpro_getLevelExpiration($level);
											if (!empty($expiration_text)) :
												?>
												<p class="<?php echo esc_attr(pmpro_get_element_class('pmpro_level-expiration')); ?>"><?php echo wp_kses_post($expiration_text); ?></p>
											<?php endif; ?>
										</td>
										<td>
											<?php if (!$has_level) : ?>
												<a aria-label="<?php echo esc_attr(sprintf(__('Select the %s membership level', 'paid-memberships-pro'), $level->name)); ?>" class="<?php echo esc_attr(pmpro_get_element_class('pmpro_btn pmpro_btn-select', 'pmpro_btn-select')); ?>" href="<?php echo esc_url(pmpro_url('checkout', '?pmpro_level=' . $level->id, 'https')); ?>"><?php esc_html_e('Select', 'paid-memberships-pro'); ?></a>
											<?php else : ?>
												<?php if (pmpro_isLevelExpiringSoon($user_level) && $level->allow_signups) : ?>
													<a aria-label="<?php echo esc_attr(sprintf(__('Renew your %s membership level', 'paid-memberships-pro'), $level->name)); ?>" class="<?php echo esc_attr(pmpro_get_element_class('pmpro_btn pmpro_btn-renew pmpro_btn-select', 'pmpro_btn-select')); ?>" href="<?php echo esc_url(pmpro_url('checkout', '?pmpro_level=' . $level->id, 'https')); ?>"><?php esc_html_e('Renew', 'paid-memberships-pro'); ?></a>
												<?php else : ?>
													<a aria-label="<?php echo esc_attr(sprintf(__('View your %s membership account', 'paid-memberships-pro'), $level->name)); ?>" class="<?php echo esc_attr(pmpro_get_element_class('pmpro_btn pmpro_btn-outline', 'pmpro_btn')); ?>" href="<?php echo esc_url(pmpro_url('account')); ?>"><?php esc_html_e('Your&nbsp;Level', 'paid-memberships-pro'); ?></a>
												<?php endif; ?>
											<?php endif; ?>
										</td>
									</tr>
								<?php } ?>
							</tbody>
						</table>
					</div>
				</div>
				<?php
			}
			?>
		</div>
	</section>
</div>
