// JobsRack: "Get the app" on the website.
// - iPhone Safari shows Apple's own "Open / Get" banner at the top (apple-itunes-app meta tag).
// - A "Get the JobsRack app" strip with the official App Store badge sits just above the site footer on every page.
// - Mobile pop-up (bottom sheet) a few seconds after a visitor arrives on a phone:
//     iPhone/iPad: "Get the JobsRack app" with an App Store button.
//     Android: a Google Play button once the app is public there; before that, "Coming soon" with Notify me.
//   Shown at most once every 7 days per browser; "Not now" or the X closes it.
// Google Play goes live by itself: the server checks the public Play page every 6 hours (cached), and once it
// loads, the Google Play badge appears in the strip and Android visitors get the Play button.
function jr_play_live() {
	if ( 'yes' === get_option( 'jr22_app_live', 'no' ) ) return true;
	$v = get_transient( 'jr_play_live2' );
	if ( false !== $v ) return '1' === $v;
	$r  = wp_remote_get( 'https://play.google.com/store/apps/details?id=com.jobsrack.app&hl=en', array( 'timeout' => 6, 'redirection' => 2 ) );
	$ok = ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r ) && false !== strpos( wp_remote_retrieve_body( $r ), 'com.jobsrack.app' );
	set_transient( 'jr_play_live2', $ok ? '1' : '0', $ok ? DAY_IN_SECONDS : 6 * HOUR_IN_SECONDS );
	return $ok;
}

add_action( 'wp_head', function () {
	if ( is_admin() ) return;
	echo '<meta name="apple-itunes-app" content="app-id=6845207086">' . "\n";
	if ( jr_play_live() ) echo '<link rel="alternate" href="android-app://com.jobsrack.app/https/' . esc_attr( wp_parse_url( home_url(), PHP_URL_HOST ) ) . '/">' . "\n";
}, 1 );

add_action( 'wp_footer', function () {
	if ( is_admin() ) return;
	$ios   = 'https://apps.apple.com/app/id6845207086';
	$badge = 'https://developer.apple.com/assets/elements/badges/download-on-the-app-store.svg';
	$play  = 'https://play.google.com/store/apps/details?id=com.jobsrack.app';
	$pbadge = 'https://play.google.com/intl/en_us/badges/static/images/badges/en_badge_web_generic.png';
	$live  = jr_play_live();
	?>
<section id="jr-app-strip" aria-label="Get the JobsRack app" style="background:#0f1b33;color:#fff;padding:22px 16px;margin:0;clear:both">
	<div style="max-width:1100px;margin:0 auto;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:14px">
		<div style="min-width:240px">
			<div style="font-size:20px;font-weight:700;line-height:1.3;color:#fff">Get the JobsRack app</div>
			<div style="font-size:15px;line-height:1.5;color:#cfd8ea;margin-top:4px">Search and apply to jobs, track your applications and get job alerts on your <?php echo $live ? 'iPhone or Android phone' : 'iPhone'; ?>. Free.</div>
			<div style="font-size:14px;line-height:1.5;color:#cfd8ea;margin-top:8px">Follow JobsRack:
				<a href="https://www.facebook.com/profile.php?id=61596825191506" target="_blank" rel="noopener" style="color:#7ee2a8;text-decoration:underline;margin-left:4px">Facebook</a>
				<span aria-hidden="true">&middot;</span>
				<a href="https://www.instagram.com/jobsrack/" target="_blank" rel="noopener" style="color:#7ee2a8;text-decoration:underline">Instagram</a>
			</div>
		</div>
		<div style="display:flex;flex-wrap:wrap;align-items:center;gap:10px">
		<a href="<?php echo esc_url( $ios ); ?>" target="_blank" rel="noopener" style="display:inline-block;line-height:0">
			<img src="<?php echo esc_url( $badge ); ?>" alt="Download on the App Store" width="150" height="50" loading="lazy" style="height:50px;width:auto;border:0">
		</a>
		<?php if ( $live ) : ?>
		<a href="<?php echo esc_url( $play ); ?>" target="_blank" rel="noopener" style="display:inline-block;line-height:0">
			<img src="<?php echo esc_url( $pbadge ); ?>" alt="Get it on Google Play" width="194" height="75" loading="lazy" style="height:74px;width:auto;border:0;margin:-12px -12px">
		</a>
		<?php endif; ?>
		</div>
	</div>
</section>

<div id="jr-app-pop" role="dialog" aria-modal="false" aria-labelledby="jr-app-pop-t" hidden style="position:fixed;left:0;right:0;bottom:0;z-index:2147483000;background:#fff;color:#14213d;box-shadow:0 -8px 30px rgba(0,0,0,.25);border-radius:18px 18px 0 0;padding:18px 18px calc(18px + env(safe-area-inset-bottom));font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;transform:translateY(110%);transition:transform .35s ease">
	<button type="button" data-jr-close aria-label="Close" style="position:absolute;top:8px;right:10px;background:none;border:0;font-size:26px;line-height:1;color:#6b7280;padding:6px;cursor:pointer">&times;</button>
	<div style="display:flex;gap:14px;align-items:center">
		<div aria-hidden="true" style="flex:none;width:56px;height:56px;border-radius:13px;background:#0f1b33;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:15px">Jobs</div>
		<div style="min-width:0">
			<div id="jr-app-pop-t" style="font-size:18px;font-weight:700;line-height:1.25">Get the JobsRack app</div>
			<div data-jr-sub style="font-size:14px;line-height:1.45;color:#4b5563;margin-top:3px">Faster job search, one-tap apply and job alerts. Free.</div>
		</div>
	</div>
	<div style="display:flex;gap:10px;margin-top:14px">
		<a data-jr-go href="<?php echo esc_url( $ios ); ?>" style="flex:1;text-align:center;background:#16a34a;color:#fff;font-weight:700;font-size:16px;padding:13px 12px;border-radius:12px;text-decoration:none">Download on the App Store</a>
		<button type="button" data-jr-close style="flex:none;background:#f3f4f6;color:#374151;border:0;font-weight:600;font-size:15px;padding:13px 16px;border-radius:12px;cursor:pointer">Not now</button>
	</div>
</div>

<script>
window.__jrPlay=<?php echo $live ? json_encode( $play ) : 'null'; ?>;
(function(){
function jrInit(){
	if(window.__jrAppInit) return; window.__jrAppInit=1;
	var s=document.getElementById('jr-app-strip'), f=document.querySelector('footer')||document.getElementById('footer');
	if(s&&f&&f.parentNode){f.parentNode.insertBefore(s,f);}

	var pop=document.getElementById('jr-app-pop'); if(!pop) return;
	var ua=navigator.userAgent||'', ios=/iPhone|iPad|iPod/.test(ua)||(navigator.platform==='MacIntel'&&navigator.maxTouchPoints>1), android=/Android/i.test(ua);
	if(!(ios||android)) return;
	if(window.navigator.standalone) return;
	var KEY='jr_app_pop_seen', WEEK=7*24*3600*1000;
	try{ var seen=+localStorage.getItem(KEY)||0; if(Date.now()-seen<WEEK) return; }catch(e){}

	function remember(){ try{ localStorage.setItem(KEY,String(Date.now())); }catch(e){} }
	function close(){ remember(); pop.style.transform='translateY(110%)'; setTimeout(function(){ pop.hidden=true; },400); }

	var go=pop.querySelector('[data-jr-go]');
	if(android && window.__jrPlay){
		go.textContent='Get it on Google Play'; go.href=window.__jrPlay; go.addEventListener('click',remember);
	} else if(android){
		var box=document.querySelector('.jr22-app');
		if(!box||!box.querySelector('input[type=email]')) return;
		pop.querySelector('#jr-app-pop-t').textContent='JobsRack app is coming to Google Play';
		pop.querySelector('[data-jr-sub]').textContent='Get an email the day the Android app launches. Free.';
		go.textContent='Notify me'; go.removeAttribute('href'); go.setAttribute('role','button'); go.style.cursor='pointer';
		go.addEventListener('click',function(e){ e.preventDefault(); close(); box.scrollIntoView({behavior:'smooth',block:'center'}); var i=box.querySelector('input[type=email]'); setTimeout(function(){ i.focus(); },500); });
	} else {
		go.addEventListener('click',remember);
	}
	[].forEach.call(pop.querySelectorAll('[data-jr-close]'),function(b){ b.addEventListener('click',close); });

	setTimeout(function(){ pop.hidden=false; requestAnimationFrame(function(){ requestAnimationFrame(function(){ pop.style.transform='translateY(0)'; }); }); }, 3500);
}
// Run once the whole page is parsed: the site's optimiser can move this script above the pop-up markup.
if(document.readyState==='loading'){ document.addEventListener('DOMContentLoaded',jrInit); } else { jrInit(); }
})();
</script>
	<?php
}, 5 );
