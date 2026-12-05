jQuery(document).ready( function() {
	if (window.__ptPrivateMeetDelegated && jQuery('#send-invite-form.pt-private-meet-form').length) {
		if (typeof(api) !== 'undefined' && typeof(args) !== 'undefined') {
			api.addListener('videoConferenceJoined', function(){
				saveMeetingStatus(args.groupId);
			});
			api.addListener('videoConferenceLeft', function () {
				leaveMeeting(args.groupId);
				const url = window.location.href;
				const slug = '/meet-group/';
				const index = url.indexOf(slug);
				const legacyIndex = index === -1 ? url.indexOf('/buddymeet/') : -1;
				if (index !== -1) {
					window.location.href = url.substring(0, index + slug.length);
				} else if (legacyIndex !== -1) {
					window.location.href = url.substring(0, legacyIndex) + slug;
				}
			});
		}
		return;
	}

	const ajaxurl = (typeof args !== 'undefined' && args.ajaxurl) ? args.ajaxurl : '/wp-admin/admin-ajax.php';

	const room = jQuery('#room').val();
	let initializeMeet = room === '' || room === undefined;
	const group_id = jQuery("input#group_id").val();

	const selectedMemberIds = new Set();
	let allSuggestions = [];
	let visibleLimit = 5;
	let searchTimer = null;

	if (jQuery('#pt-member-suggestions-list').length) {
		fetchMemberSuggestions('');
	} else {
		autocomplete(jQuery('#room').val());
	}

	jQuery('#send-invite-form #stopCall').on( 'click', function(e) {
		e.preventDefault();
		const currentRoom = jQuery('#room').val();
		if (!currentRoom) {
			const url = window.location.href;
			const meetSlug = url.indexOf('/meet-group/') !== -1 ? '/meet-group/' : '/buddymeet/';
			const idx = url.indexOf(meetSlug);
			if (idx !== -1) {
				window.location.href = url.substring(0, idx + meetSlug.length) + 'group/';
			} else {
				window.history.back();
			}
			return;
		}

		const data = {
			'action' : 'members_delete_room',
			'room' :  currentRoom,
			'group_id' :  group_id,
			'_wpnonce': jQuery("input#_wpnonce_members_delete_room").val(),
		};

		jQuery.ajax({
			type: "POST",
			url: ajaxurl,
			data: data,
			success: function(response){
				const url = JSON.parse(response);
				if(url.redirect) {
					window.location = url.redirect;
				}
			},
			error: function(data){
			}
		});
	});

	jQuery('#send-invite-form #sendInviteButton').on( 'click', function(e) {
		const users = [];

		jQuery('#meet-invite-list').find('li').each(function(index,value) {
			users.push( jQuery(this).attr('id').split('-')[1] );
			jQuery(this).addClass('autocomplete-loading');
		});

		// set ajax data
		const data = {
			'action' : 'members_send_invites',
			'users': users,
			'room_name': jQuery('#room_name').val(),
			'room': jQuery('#room').val(),
			'group_id' :  group_id,
			'initialize': initializeMeet,
			'_wpnonce': jQuery("input#_wpnonce_send_invites").val(),
		};

		jQuery.ajax({
			type: "POST",
			url: ajaxurl,
			data: data,
			success: function(response){
				if(response) {
					const url = JSON.parse(response);
					if(url.redirect){
						window.location = url.redirect;
					}
				}
				jQuery('#meet-invite-list').find('li').remove();
				selectedMemberIds.clear();

				//we only initialize the meet once until it gets explicitly closed
				initializeMeet = false;
				if (jQuery('#pt-member-suggestions-list').length) {
					fetchMemberSuggestions(jQuery('#send-to-input').val().trim());
				} else {
					autocomplete(jQuery('#room').val());
				}
				buddymeet_refresh_buttons_state();
			},
			error: function(data){
			}
		});

		e.preventDefault();

	});

	jQuery('#active-rooms').on( 'change', function(e) {
		const selectedRoom = jQuery('#active-rooms').val();
		const locationHref = window.location.href;
		const meetSlug = locationHref.indexOf('meet-group/') !== -1 ? 'meet-group/' : 'buddymeet/';
		const idx = locationHref.indexOf(meetSlug);
		if (idx !== -1) {
			window.location = locationHref.substr(0, idx) + meetSlug + 'members/' + selectedRoom;
		}

		e.preventDefault();
	});

	jQuery('#room_name').on( 'keyup change input', function(e) {
		buddymeet_refresh_buttons_state();
	});

	jQuery('#send-to-input').on( 'input', function() {
		const term = jQuery(this).val().trim();
		clearTimeout(searchTimer);
		searchTimer = setTimeout(function() {
			visibleLimit = 5;
			fetchMemberSuggestions(term);
		}, 220);
	});

	jQuery('#pt-member-suggestions-more').on( 'click', function() {
		visibleLimit = allSuggestions.length;
		renderMemberSuggestions();
	});

	jQuery('#pt-member-suggestions-list').on( 'click', '.pt-pm-invite-toggle', function() {
		const $btn = jQuery(this);
		const uid = String($btn.data('user-id'));
		if (!uid) return;

		if (selectedMemberIds.has(uid)) {
			selectedMemberIds.delete(uid);
			jQuery('#meet-invite-list').find('#uid-' + uid).remove();
		} else {
			selectedMemberIds.add(uid);
			if (!jQuery('#meet-invite-list').find('#uid-' + uid).length) {
				jQuery('#meet-invite-list').append(jQuery('<li/>', { id: 'uid-' + uid }));
			}
		}

		const isSelected = selectedMemberIds.has(uid);
		$btn.toggleClass('is-selected', isSelected);
		$btn.html(isSelected
			? '<span class="pt-pm-btn-icon">&#10003;</span> Selected'
			: '<span class="pt-pm-btn-icon">+</span> Invite'
		);
		buddymeet_refresh_buttons_state();
	});

	buddymeet_refresh_buttons_state();

	function fetchMemberSuggestions(term) {
		const $input = jQuery('#send-to-input');
		$input.addClass('autocomplete-loading');

		const data = {
			'action': 'members_autocomplete',
			'group_id': group_id,
			'_wpnonce': jQuery("input#_wpnonce_members_autocomplete").val(),
			'term': term,
			'room': jQuery('#room').val() || ''
		};

		jQuery.ajax({
			type: "POST",
			url: ajaxurl,
			data: data,
			success: function(res) {
				$input.removeClass('autocomplete-loading');
				try {
					allSuggestions = res ? JSON.parse(res) : [];
				} catch (err) {
					allSuggestions = [];
				}
				if (!Array.isArray(allSuggestions)) {
					allSuggestions = [];
				}
				jQuery('#pt-member-suggestions-count').text('Suggested members (' + allSuggestions.length + ')');
				renderMemberSuggestions();
			},
			error: function() {
				$input.removeClass('autocomplete-loading');
				allSuggestions = [];
				jQuery('#pt-member-suggestions-count').text('Suggested members (0)');
				renderMemberSuggestions();
			}
		});
	}

	function renderMemberSuggestions() {
		const $list = jQuery('#pt-member-suggestions-list');
		const $footer = jQuery('#pt-member-suggestions-footer');
		$list.empty();

		if (!allSuggestions.length) {
			$list.append(jQuery('<li/>', {
				'class': 'pt-pm-suggestions-empty',
				text: 'No matching members found.'
			}));
			$footer.hide();
			return;
		}

		const itemsToShow = allSuggestions.slice(0, visibleLimit);
		itemsToShow.forEach(function(item) {
			const uid = String(item.value);
			const isSelected = selectedMemberIds.has(uid);
			const displayName = item.name || item.label || '';

			const $li = jQuery('<li/>', { 'class': 'pt-pm-suggestion-item' });
			const $userWrap = jQuery('<div/>', { 'class': 'pt-pm-suggestion-user' });
			const $avatarWrap = jQuery('<div/>', { 'class': 'pt-pm-avatar-wrap' });

			if (item.avatar) {
				$avatarWrap.append(jQuery('<img/>', {
					'class': 'pt-pm-avatar',
					src: item.avatar,
					alt: displayName
				}));
			} else {
				const initial = displayName ? displayName.charAt(0).toUpperCase() : '?';
				$avatarWrap.append(jQuery('<span/>', {
					'class': 'pt-pm-avatar pt-pm-avatar-fallback',
					text: initial
				}));
			}

			if (item.is_online) {
				$avatarWrap.append(jQuery('<span/>', { 'class': 'pt-pm-online-dot', title: 'Online' }));
			}

			const $name = jQuery('<span/>', {
				'class': 'pt-pm-member-name',
				text: displayName
			});

			$userWrap.append($avatarWrap, $name);

			const $btn = jQuery('<button/>', {
				type: 'button',
				'class': 'pt-pm-invite-toggle' + (isSelected ? ' is-selected' : ''),
				'data-user-id': uid
			}).html(isSelected
				? '<span class="pt-pm-btn-icon">&#10003;</span> Selected'
				: '<span class="pt-pm-btn-icon">+</span> Invite'
			);

			$li.append($userWrap, $btn);
			$list.append($li);
		});

		if (allSuggestions.length > visibleLimit) {
			$footer.show();
		} else {
			$footer.hide();
		}
	}

	function autocomplete(room){
		const options = {
			minLength: 3,
			select: buddymeet_on_autocomplete_select,
			source: function( request, response ) {
				jQuery('#send-to-input').addClass('autocomplete-loading');

				const data =  {
					'action': 'members_autocomplete',
					'group_id' :  group_id,
					'_wpnonce': jQuery("input#_wpnonce_members_autocomplete").val(),
					'term':  request.term,
					'room': room
				};

				jQuery.ajax({
					type: "POST",
					url: ajaxurl,
					data: data,
					success: function(data){
						jQuery('#send-to-input').removeClass('autocomplete-loading');
						if(data){
							response(JSON.parse(data));
						}
					},
					error: function(data){}
				});
			}
		};

		if (jQuery('#send-to-input').autocomplete(options).autocomplete( "instance" )) {
			jQuery('#send-to-input').autocomplete(options).autocomplete("instance")
				._renderItem = function (ul, item) {
				return jQuery("<li>")
					.append("<div>" + item.label + "</div>")
					.appendTo(ul);
			}
		}
	}

	function buddymeet_on_autocomplete_select( event, ui) {
		const member_id = ui.item.value;
		// Put the item in the invite list
		jQuery('#send-to-input').addClass('autocomplete-loading');

		const data =  {
			'action': 'members_add_to_invite_list',
			'_wpnonce': jQuery("input#_wpnonce_members_add_invite").val(),
			'member_id': member_id,
			'group_id': group_id
		};

		jQuery.ajax({
			type: "POST",
			url: ajaxurl,
			data: data,
			success: function(response){
				jQuery('.ajax-loader').toggle();

				if(response) {
					jQuery('#meet-invite-list').append(response);

					jQuery('.action a').click(function(){
						jQuery(this).closest('li').remove();
						buddymeet_refresh_buttons_state();
					});
				}

				jQuery('#send-to-input').removeClass('autocomplete-loading');

				// Refresh the submit button state
				buddymeet_refresh_buttons_state();
			},
			error: function(data){
			}
		});

		// Remove the value from the input element
		jQuery('#edit-task-assign-to').val('');

		return false;
	}

	function buddymeet_refresh_buttons_state(){

		const hasInvites = jQuery( '#meet-invite-list li' ).length;
		const roomName = jQuery( '#room_name' ).val();
		const hasRoomName = roomName !== '' && roomName !== undefined && roomName.trim() !== '';
		const $sendBtn = jQuery( '#send-invite-form #sendInviteButton' );

		$sendBtn.val(hasInvites > 0 ? 'Send Invites (' + hasInvites + ')' : 'Send Invites');

		if ( hasInvites && hasRoomName) {
			$sendBtn.prop( 'disabled', false ).removeClass( 'submit-disabled' );
		} else {
			$sendBtn.prop( 'disabled', true ).addClass( 'submit-disabled' );
		}

		if(typeof(api) != "undefined"){
			jQuery( '#stopCall' ).prop( 'disabled', false ).removeClass( 'submit-disabled' );
			jQuery( '#room_name' ).prop( 'disabled', true );

			api.addListener('videoConferenceJoined', function(){
				saveMeetingStatus(args.groupId);
			});

			api.addListener("videoConferenceLeft", function () {
				 leaveMeeting(args.groupId);
				const url = window.location.href;
				const slug = '/meet-group/';
				const index = url.indexOf(slug);
				const legacyIndex = index === -1 ? url.indexOf('/buddymeet/') : -1;

				if (index !== -1) {
					window.location.href = url.substring(0, index + slug.length);
				} else if (legacyIndex !== -1) {
					window.location.href = url.substring(0, legacyIndex) + slug;
				}

			});
		} else {
			jQuery( '#stopCall' ).prop( 'disabled', false ).removeClass( 'submit-disabled' );
			jQuery( '#room_name' ).prop( 'disabled', false );
		}
	}
});


function saveMeetingStatus(groupId) {

    fetch('https://dev.pt-solution.vn/wp-admin/admin-ajax.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded'
        },
        body: new URLSearchParams({
            action: 'pt_join_meeting',
            group_id: groupId   // groupId lấy từ URL hoặc PHP truyền sang JS
        })
    })
    .then(r => r.json())
    .then(data => {
        console.log(data);
    });

}

function leaveMeeting(groupId) {

    fetch('https://dev.pt-solution.vn/wp-admin/admin-ajax.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded'
        },
        body: new URLSearchParams({
            action: 'pt_leave_meeting',
            group_id: groupId
        })
    });

}