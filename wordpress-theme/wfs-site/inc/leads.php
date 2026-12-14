<?php
/**
 * Recepción de formularios: guarda el lead y lo envía por correo.
 *
 * Los tres formularios del sitio (cotización, contacto y garantía) postean
 * aquí. Cada envío se guarda primero como registro en WordPress y después se
 * despacha por correo, de modo que si el correo falla el lead no se pierde.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Destinatarios de fabrica. El primero va en Para; el resto en copia oculta. */
function wfs_lead_recipients_default() {
	return array(
		'antonello@westernfencesupply.com',
		'crm+A1AN6482169aaf302a7fe4.ls.32@bcc.marketing360.com',
		'crm+A1AN6482169aaf302a7fe4.ls.34@bcc.marketing360.com',
		'marketing360+A1AN6482169aaf302a7fe4@bcc.mad360.net',
	);
}

/** Destinatarios. Se pueden cambiar en Ajustes → Escritura, o por filtro. */
function wfs_lead_recipients() {
	$saved = get_option( 'wfs_lead_recipients' );
	$list  = $saved ? preg_split( '/[\s,;]+/', $saved ) : wfs_lead_recipients_default();
	$list = array_values( array_filter( array_map( 'trim', $list ), 'is_email' ) );
	return apply_filters( 'wfs_lead_recipients', $list );
}

/**
 * Anade los destinatarios nuevos a la lista guardada.
 *
 * Si alguien ya edito la lista en Ajustes → Escritura, la opcion pisa a los
 * valores de fabrica y los correos nuevos nunca llegarian. Esto los agrega una
 * sola vez, sin tocar lo que el cliente haya puesto ni duplicar lo que ya este.
 */
function wfs_lead_recipients_migrate() {
	if ( get_option( 'wfs_lead_recipients_v' ) === '2' ) { return; }
	update_option( 'wfs_lead_recipients_v', '2' );

	$saved = get_option( 'wfs_lead_recipients' );
	if ( ! $saved ) { return; }   // sin opcion guardada mandan los de fabrica

	$list    = array_filter( array_map( 'trim', preg_split( '/[\s,;]+/', $saved ) ) );
	$lower   = array_map( 'strtolower', $list );
	$changed = false;
	foreach ( wfs_lead_recipients_default() as $email ) {
		if ( ! in_array( strtolower( $email ), $lower, true ) ) {
			$list[]  = $email;
			$lower[] = strtolower( $email );
			$changed = true;
		}
	}
	if ( $changed ) { update_option( 'wfs_lead_recipients', implode( "\n", $list ) ); }
}
add_action( 'after_switch_theme', 'wfs_lead_recipients_migrate' );
add_action( 'init', 'wfs_lead_recipients_migrate' );

/** Etiquetas y orden de los campos en el correo, por formulario. */
function wfs_lead_fields( $form ) {
	$sets = array(
		'quote'    => array(
			'name'         => 'Name',
			'company'      => 'Company',
			'phone'        => 'Phone Number',
			'email'        => 'Email',
			'audience'     => 'Customer Type',
			'project_type' => 'Project Type',
			'source'       => 'How They Heard About Us',
			'details'      => 'Project Details',
			/* Solo vienen del configurador de Get a Quote (formulario prellenado). */
			'configuration' => 'Fence Configuration',
			'drawing_link'  => 'Drawing Tool Link',
		),
		'contact'  => array(
			'name'    => 'Name',
			'phone'   => 'Phone Number',
			'email'   => 'Email',
			'message' => 'Message',
		),
		'warranty' => array(
			'name'        => 'Name',
			'phone'       => 'Phone Number',
			'email'       => 'Email',
			'po'          => 'PO / Invoice #',
			'install'     => 'Install Date',
			'material'    => 'Material / System',
			'description' => "What's Happening",
		),
	);
	$fields = isset( $sets[ $form ] ) ? $sets[ $form ] : $sets['quote'];
	return apply_filters( 'wfs_lead_fields', $fields, $form );
}

function wfs_form_label( $form ) {
	$labels = array(
		'quote'    => 'Material Quote Request',
		'contact'  => 'Contact Message',
		'warranty' => 'Warranty Claim',
	);
	return isset( $labels[ $form ] ) ? $labels[ $form ] : 'Website Lead';
}

/**
 * Arma el cuerpo del correo: etiqueta, valor y una línea separadora.
 */
function wfs_lead_body( $form, $data, $attachments, $meta ) {
	$rule = str_repeat( '_', 73 );
	$out  = '';

	foreach ( wfs_lead_fields( $form ) as $key => $label ) {
		$value = isset( $data[ $key ] ) ? trim( (string) $data[ $key ] ) : '';
		if ( '' === $value ) {
			/* Los campos del configurador se omiten cuando el envio no viene de ahi. */
			if ( in_array( $key, array( 'configuration', 'drawing_link' ), true ) ) { continue; }
			$value = '(not provided)';
		}
		$out .= $label . ":\n" . $value . "\n" . $rule . "\n\n";
	}

	if ( $attachments ) {
		$names = array();
		foreach ( $attachments as $path ) { $names[] = basename( $path ); }
		$out .= "Attachments:\n" . implode( "\n", $names ) . "\n" . $rule . "\n\n";
	}

	$out .= "Form Submission Information:\n";
	$out .= "Form:\n" . wfs_form_label( $form ) . "\n";
	$out .= "Page:\n" . $meta['url'] . "\n";
	$out .= "Date of Submission:\n" . $meta['date'] . "\n";
	$out .= "Time of Submission\n" . $meta['time'] . "\n";
	$out .= $rule . "\n";

	return $out;
}

/** Tipo de registro donde queda guardado cada envío. */
function wfs_register_lead_type() {
	register_post_type( 'wfs_lead', array(
		'label'         => 'Leads',
		'public'        => false,
		'show_ui'       => true,
		'show_in_menu'  => true,
		'menu_icon'     => 'dashicons-email-alt',
		'supports'      => array( 'title', 'editor' ),
		'capabilities'  => array( 'create_posts' => 'do_not_allow' ),
		'map_meta_cap'  => true,
	) );
}
add_action( 'init', 'wfs_register_lead_type' );

/** Ruta REST a la que postean los formularios. */
add_action( 'rest_api_init', function () {
	register_rest_route( 'wfs/v1', '/lead', array(
		'methods'             => 'POST',
		'callback'            => 'wfs_handle_lead',
		'permission_callback' => '__return_true',
	) );
} );

/** Adjuntos permitidos. */
function wfs_lead_attachments() {
	if ( empty( $_FILES ) ) { return array(); }

	$allowed = array( 'pdf', 'jpg', 'jpeg', 'png', 'heic', 'webp', 'gif' );
	$max     = 20 * 1024 * 1024;
	$out     = array();

	foreach ( $_FILES as $field => $file ) {
		$names = is_array( $file['name'] ) ? $file['name'] : array( $file['name'] );
		foreach ( array_keys( $names ) as $i ) {
			$name = is_array( $file['name'] ) ? $file['name'][ $i ] : $file['name'];
			$tmp  = is_array( $file['tmp_name'] ) ? $file['tmp_name'][ $i ] : $file['tmp_name'];
			$size = is_array( $file['size'] ) ? $file['size'][ $i ] : $file['size'];
			if ( ! $name || ! $tmp || ! is_uploaded_file( $tmp ) ) { continue; }
			if ( $size > $max ) { continue; }
			$ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
			if ( ! in_array( $ext, $allowed, true ) ) { continue; }

			$upload = wp_upload_bits( sanitize_file_name( $name ), null, file_get_contents( $tmp ) );
			if ( empty( $upload['error'] ) ) { $out[] = $upload['file']; }
		}
	}
	return $out;
}

/**
 * Envio por SMTP propio (Amazon SES), sin depender del plugin del sitio.
 *
 * El servicio SMTP conectado al WordPress del cliente se quedo sin creditos
 * ("Maximum credits exceeded") y TODOS los correos del formulario mueren ahi.
 * Con estas constantes en wp-config.php, los correos del formulario salen por
 * SES directamente y el plugin roto deja de importar:
 *
 *   define( 'WFS_SMTP_HOST', 'email-smtp.us-east-1.amazonaws.com' );
 *   define( 'WFS_SMTP_USER', 'AKIA...' );          // credencial SMTP de SES
 *   define( 'WFS_SMTP_PASS', '...' );
 *   define( 'WFS_SMTP_FROM', 'no-reply@westernfencesupply.com' ); // dominio verificado en SES
 *
 * Solo toca los correos de los formularios: el resto del correo del sitio
 * sigue su camino normal.
 */
function wfs_smtp_configured() {
	return defined( 'WFS_SMTP_HOST' ) && defined( 'WFS_SMTP_USER' ) && defined( 'WFS_SMTP_PASS' );
}

add_action( 'phpmailer_init', function ( $phpmailer ) {
	if ( empty( $GLOBALS['wfs_smtp_active'] ) || ! wfs_smtp_configured() ) { return; }
	$phpmailer->isSMTP();
	$phpmailer->Host       = WFS_SMTP_HOST;
	$phpmailer->SMTPAuth   = true;
	$phpmailer->Username   = WFS_SMTP_USER;
	$phpmailer->Password   = WFS_SMTP_PASS;
	$phpmailer->Port       = defined( 'WFS_SMTP_PORT' ) ? WFS_SMTP_PORT : 587;
	$phpmailer->SMTPSecure = 'tls';
	if ( defined( 'WFS_SMTP_FROM' ) ) {
		$phpmailer->setFrom( WFS_SMTP_FROM, 'Western Fence Supply' );
	}
}, PHP_INT_MAX );

/**
 * Envio de los formularios.
 *
 * Con las constantes WFS_SMTP_* puestas NO se usa wp_mail: el plugin de
 * correo del sitio lo reemplaza entero y manda por su propia API (la que
 * responde "Maximum credits exceeded"), asi que un gancho en phpmailer_init
 * nunca llega a correr. Aqui se habla SMTP directamente con el PHPMailer que
 * trae WordPress, y ningun plugin puede interceptarlo.
 *
 * Sin las constantes, cae a wp_mail como siempre.
 */
function wfs_mail( $to, $subject, $body, $headers = array(), $attachments = array() ) {
	if ( ! wfs_smtp_configured() ) {
		$GLOBALS['wfs_smtp_active'] = true;
		$sent = wp_mail( $to, $subject, $body, $headers, $attachments );
		$GLOBALS['wfs_smtp_active'] = false;
		return $sent;
	}

	if ( ! class_exists( 'PHPMailer\\PHPMailer\\PHPMailer' ) ) {
		require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
		require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
		require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
	}

	try {
		$mail = new PHPMailer\PHPMailer\PHPMailer( true );
		$mail->isSMTP();
		$mail->Host       = WFS_SMTP_HOST;
		$mail->SMTPAuth   = true;
		$mail->Username   = WFS_SMTP_USER;
		$mail->Password   = WFS_SMTP_PASS;
		$mail->Port       = defined( 'WFS_SMTP_PORT' ) ? WFS_SMTP_PORT : 587;
		$mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
		$mail->CharSet    = 'UTF-8';
		$mail->isHTML( false );

		$from = defined( 'WFS_SMTP_FROM' ) ? WFS_SMTP_FROM : WFS_SMTP_USER;
		$mail->setFrom( $from, 'Western Fence Supply' );
		$mail->addAddress( $to );

		foreach ( (array) $headers as $h ) {
			if ( stripos( $h, 'Reply-To:' ) === 0 ) {
				/* "Reply-To: Nombre <correo>" o "Reply-To: correo" */
				$v = trim( substr( $h, 9 ) );
				if ( preg_match( '/^(.*)<([^>]+)>$/', $v, $m ) ) {
					$mail->addReplyTo( trim( $m[2] ), trim( $m[1] ) );
				} elseif ( is_email( $v ) ) {
					$mail->addReplyTo( $v );
				}
			} elseif ( stripos( $h, 'Bcc:' ) === 0 ) {
				$v = trim( substr( $h, 4 ) );
				if ( is_email( $v ) ) { $mail->addBCC( $v ); }
			}
		}

		foreach ( (array) $attachments as $file ) {
			if ( $file && file_exists( $file ) ) { $mail->addAttachment( $file ); }
		}

		$mail->Subject = $subject;
		$mail->Body    = $body;
		$mail->send();
		return true;
	} catch ( Throwable $e ) {
		$GLOBALS['wfs_mail_error'] = 'SMTP: ' . $e->getMessage();
		/* Respaldo (2026-10-20): cinco semanas de leads sin correo porque el
		   SMTP rechazaba las credenciales. Si el SMTP falla, el aviso sale por
		   el correo del host (wp_mail) antes que no salir. El error del SMTP
		   queda registrado igual para que se arreglen las credenciales. */
		$GLOBALS['wfs_smtp_active'] = false;
		$ok = wp_mail( $to, $subject, $body, $headers, $attachments );
		if ( $ok ) {
			update_option( 'wfs_last_mail_error', gmdate( 'Y-m-d H:i' ) . ' UTC · ' . $GLOBALS['wfs_mail_error'] . ' (delivered through the host mailer as a fallback; renew the SMTP credentials)' );
			$GLOBALS['wfs_mail_error'] = '';
			return true;
		}
		return false;
	}
}

/** Guarda el motivo exacto por el que PHPMailer no pudo enviar. */
function wfs_capture_mail_error( $wp_error ) {
	$GLOBALS['wfs_mail_error'] = $wp_error instanceof WP_Error
		? $wp_error->get_error_message()
		: 'unknown';
}
add_action( 'wp_mail_failed', 'wfs_capture_mail_error' );

/**
 * Envía y, si falla, reintenta sin adjuntos.
 *
 * Un adjunto ilegible hace que PHPMailer aborte el correo entero. Antes de
 * dar el envío por perdido conviene intentarlo sin el archivo: es preferible
 * que el lead llegue sin plano a que no llegue.
 */
function wfs_send_lead_mail( $to, $subject, $body, $headers, $attachments ) {
	$GLOBALS['wfs_mail_error'] = '';
	$sent = wfs_mail( $to, $subject, $body, $headers, $attachments );
	if ( $sent ) { return array( true, '', false ); }

	$first = $GLOBALS['wfs_mail_error'];

	if ( $attachments ) {
		$note = $body . "\nNote: the attachment could not be sent with this email. "
			. "It is stored with the lead in WordPress.\n";
		$GLOBALS['wfs_mail_error'] = '';
		$sent = wfs_mail( $to, $subject, $note, $headers );
		if ( $sent ) { return array( true, $first, true ); }
	}

	return array( false, $first ? $first : $GLOBALS['wfs_mail_error'], false );
}

/**
 * Confirmacion al remitente: "tu solicitud llego bien al sitio de WFS".
 * En el idioma en que navegaba (el formulario manda _lang), con los datos
 * de contacto reales por si necesita algo antes de que le respondan.
 */
function wfs_send_confirmation( $email, $name, $form, $lang ) {
	$es = ( 'ES' === strtoupper( (string) $lang ) );

	$what = array(
		'quote'    => $es ? 'tu solicitud de cotización de material' : 'your material quote request',
		'contact'  => $es ? 'tu mensaje' : 'your message',
		'warranty' => $es ? 'tu reclamo de garantía' : 'your warranty claim',
	);
	$next = array(
		'quote'    => $es
			? 'Uno de nuestros representantes te responderá en un plazo de 24 horas hábiles con existencias, precios y tiempo de entrega.'
			: 'One of our reps will get back to you within 24 business hours with stock, pricing and lead time.',
		'contact'  => $es
			? 'Respondemos en horario laboral, normalmente el mismo día.'
			: 'We reply during business hours, usually the same day.',
		'warranty' => $es
			? 'Nuestro equipo de garantías te enviará por correo un número de reclamo y los siguientes pasos.'
			: 'Our warranty team will email you a claim number and next steps.',
	);
	$w = isset( $what[ $form ] ) ? $what[ $form ] : $what['quote'];
	$n = isset( $next[ $form ] ) ? $next[ $form ] : $next['quote'];

	$subject = $es
		? 'Recibimos tu solicitud, Western Fence Supply'
		: 'We received your request, Western Fence Supply';

	$body  = ( $es ? 'Hola ' : 'Hi ' ) . $name . ",

";
	$body .= ( $es
		? "Gracias por escribirnos. Confirmamos que $w llegó correctamente a través del sitio de Western Fence Supply. $n"
		: "Thanks for reaching out. This is a confirmation that $w was received through the Western Fence Supply website. $n" ) . "

";
	$body .= ( $es ? "Si necesitas algo antes, llámanos:" : "If you need anything sooner, give us a call:" ) . "

";
	$body .= "Fort Myers, HQ
(239) 465-2482 · 2621 Fowler St, Fort Myers, FL 33901
";
	$body .= ( $es ? "Lun-Vie 7:30am-3:30pm · Sáb 7am-12pm

" : "Mon-Fri 7:30am-3:30pm · Sat 7am-12pm

" );
	$body .= "Port Charlotte
(941) 467-5821 · 1145 Enterprise Dr, Port Charlotte, FL 33953
";
	$body .= ( $es ? "Lun-Vie 7:30am-3:30pm · Sáb 7-11:30am

" : "Mon-Fri 7:30am-3:30pm · Sat 7-11:30am

" );
	$body .= "Western Fence Supply
https://westernfencesupply.com
";

	$headers = array(
		'Content-Type: text/plain; charset=UTF-8',
		'Reply-To: Western Fence Supply <sales@westernfencesupply.com>',
	);
	return wfs_mail( $email, $subject, $body, $headers );
}

/**
 * Nombres de fuente acordados (nov 2026): google, gbp, meta y tiktok, para
 * que formularios y llamadas se lean igual en Odoo. Mismo criterio que
 * apps/wfs-attribution.js: variantes comunes se unifican y, si no hay
 * utm_source, la fuente sale del identificador de clic.
 */
function wfs_normalize_source( $source, $tracking ) {
	$aliases = array(
		'google' => array( 'google', 'googleads', 'google-ads', 'google_ads', 'adwords', 'google.com', 'gads' ),
		'gbp'    => array( 'gbp', 'gmb', 'google-business', 'google_business', 'googlebusiness', 'google-business-profile', 'google_business_profile', 'google-my-business', 'google_my_business', 'business-profile' ),
		'meta'   => array( 'meta', 'facebook', 'fb', 'instagram', 'ig', 'facebook.com', 'instagram.com', 'meta-ads', 'meta_ads', 'facebook-ads', 'facebook_ads', 'fb-ads', 'fb_ads', 'm.facebook.com', 'l.facebook.com' ),
		'tiktok' => array( 'tiktok', 'tik-tok', 'tik_tok', 'tiktok-ads', 'tiktok_ads', 'tiktok.com', 'tt' ),
	);
	$source = strtolower( (string) $source );
	foreach ( $aliases as $name => $list ) {
		if ( in_array( $source, $list, true ) ) { return $name; }
	}
	if ( '' === $source ) {
		foreach ( array( 'gclid' => 'google', 'fbclid' => 'meta', 'ttclid' => 'tiktok' ) as $key => $name ) {
			if ( ! empty( $tracking[ $key ] ) ) { return $name; }
		}
	}
	return $source;
}

/**
 * Datos de campana del envio, con una lista fija de claves: siempre estan
 * todas, vacias si no hay valor. Llegan como _attribution (JSON) y _form_name;
 * el prefijo "_" evita que entren al correo o a Odoo sin pasar por aqui.
 */
function wfs_lead_tracking( $raw, $form, $meta ) {
	$decoded = array();
	if ( isset( $raw['_attribution'] ) && is_string( $raw['_attribution'] ) && strlen( $raw['_attribution'] ) <= 4096 ) {
		$parsed = json_decode( $raw['_attribution'], true );
		if ( is_array( $parsed ) ) { $decoded = $parsed; }
	}

	$tracking = array();
	foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ) as $key ) {
		$value            = isset( $decoded[ $key ] ) && is_scalar( $decoded[ $key ] ) ? (string) $decoded[ $key ] : '';
		$tracking[ $key ] = strtolower( substr( sanitize_text_field( $value ), 0, 150 ) );
	}
	/* Los click IDs distinguen mayusculas: no se cambian. */
	foreach ( array( 'gclid', 'fbclid', 'ttclid' ) as $key ) {
		$value            = isset( $decoded[ $key ] ) && is_scalar( $decoded[ $key ] ) ? (string) $decoded[ $key ] : '';
		$tracking[ $key ] = substr( sanitize_text_field( $value ), 0, 255 );
	}
	foreach ( array( 'landing_page', 'referrer' ) as $key ) {
		$value            = isset( $decoded[ $key ] ) && is_scalar( $decoded[ $key ] ) ? (string) $decoded[ $key ] : '';
		$tracking[ $key ] = substr( esc_url_raw( $value ), 0, 500 );
	}

	$tracking['utm_source'] = wfs_normalize_source( $tracking['utm_source'], $tracking );

	$name                  = isset( $raw['_form_name'] ) && is_string( $raw['_form_name'] ) ? sanitize_text_field( $raw['_form_name'] ) : '';
	$tracking['form_name'] = $name ? substr( $name, 0, 100 ) : $form;
	$tracking['page_url']  = $meta['url'];

	return $tracking;
}

/** Los parametros de campana solo van a Odoo cuando Captivea confirme que los recibe. */
function wfs_odoo_send_attribution() {
	return defined( 'WFS_ODOO_SEND_ATTRIBUTION' ) && WFS_ODOO_SEND_ATTRIBUTION;
}

/**
 * Push a copy of the lead (with attachments) to Odoo CRM (crm.lead).
 * Waits for the answer so each lead records whether Odoo accepted it. A failure
 * here never stops the website flow (WP post + email).
 */
function wfs_push_lead_to_odoo( $form, $data, $meta, $attachments = array(), $tracking = array(), $lead_id = 0 ) {
	if ( ! defined( 'WFS_ODOO_LEAD_URL' ) || ! defined( 'WFS_ODOO_LEAD_KEY' ) ) { return; }

	$payload = array_merge( $data, wfs_odoo_send_attribution() ? $tracking : array(), array(
		'form' => $form,
		'url'  => $meta['url'],
	) );

	$attachment_payload = array();
	foreach ( (array) $attachments as $path ) {
		if ( ! file_exists( $path ) ) { continue; }
		$content = file_get_contents( $path );
		if ( false === $content ) { continue; }
		$filetype = wp_check_filetype( $path );
		$attachment_payload[] = array(
			'filename'       => basename( $path ),
			'content_base64' => base64_encode( $content ),
			'mime_type'      => $filetype['type'] ? $filetype['type'] : 'application/octet-stream',
		);
	}
	if ( $attachment_payload ) {
		$payload['attachments'] = $attachment_payload;
	}

	$response = wp_remote_post( WFS_ODOO_LEAD_URL, array(
		'timeout'  => 15,
		'blocking' => true,
		'headers'  => array(
			'Content-Type' => 'application/json',
			'X-WFS-Key'    => WFS_ODOO_LEAD_KEY,
		),
		'body'     => wp_json_encode( $payload ),
	) );

	if ( ! $lead_id ) { return; }

	if ( is_wp_error( $response ) ) {
		update_post_meta( $lead_id, '_wfs_odoo_status', 'failed' );
		update_post_meta( $lead_id, '_wfs_odoo_error', substr( $response->get_error_message(), 0, 300 ) );
		return;
	}

	$code   = (int) wp_remote_retrieve_response_code( $response );
	$answer = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( $code >= 200 && $code < 300 && ! ( is_array( $answer ) && ! empty( $answer['error'] ) ) ) {
		update_post_meta( $lead_id, '_wfs_odoo_status', 'sent' );
		return;
	}
	update_post_meta( $lead_id, '_wfs_odoo_status', 'failed' );
	update_post_meta( $lead_id, '_wfs_odoo_error', 'HTTP ' . $code . ': ' . substr( wp_remote_retrieve_body( $response ), 0, 300 ) );
}

/**
 * Procesa el envío: valida, guarda y despacha.
 */
function wfs_handle_lead( WP_REST_Request $request ) {
	/* Freno simple contra envíos automáticos: 5 por IP cada 10 minutos. */
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0';
	$key = 'wfs_lead_' . md5( $ip );
	$hits = (int) get_transient( $key );
	if ( $hits >= 5 ) {
		return new WP_REST_Response( array( 'ok' => false, 'message' => 'Too many submissions. Please call us at (239) 465-2482.' ), 429 );
	}
	set_transient( $key, $hits + 1, 10 * MINUTE_IN_SECONDS );

	$raw  = $request->get_body_params();
	$form = isset( $raw['_form'] ) ? sanitize_key( $raw['_form'] ) : 'quote';

	$data = array();
	foreach ( $raw as $k => $v ) {
		if ( '_' === substr( $k, 0, 1 ) ) { continue; }
		$data[ sanitize_key( $k ) ] = sanitize_textarea_field( (string) $v );
	}

	$email = isset( $data['email'] ) ? sanitize_email( $data['email'] ) : '';
	$name  = isset( $data['name'] ) ? $data['name'] : '';

	if ( ! $name ) {
		return new WP_REST_Response( array( 'ok' => false, 'message' => 'Please enter your name.' ), 400 );
	}
	/* El navegador acepta "you@company" sin dominio; nosotros no, porque a esa
	   direccion no llega nada. Se dice exactamente que falta. */
	if ( ! is_email( $email ) ) {
		return new WP_REST_Response( array(
			'ok'      => false,
			'message' => 'Please check your email address. It needs a full domain, like name@company.com.',
		), 400 );
	}

	/* Telefono: solo numeros y signos de formato, entre 10 y 15 digitos. */
	$phone = isset( $data['phone'] ) ? trim( $data['phone'] ) : '';
	if ( '' !== $phone ) {
		$phone_digits = strlen( preg_replace( '/\D/', '', $phone ) );
		if ( preg_match( '/[^0-9()+.\-\s]/', $phone ) || $phone_digits < 10 || $phone_digits > 15 ) {
			return new WP_REST_Response( array(
				'ok'      => false,
				'message' => 'Please enter a valid 10-digit phone number, like (239) 555-0142.',
			), 400 );
		}
	}

	$meta = array(
		'url'  => isset( $raw['_url'] ) ? esc_url_raw( $raw['_url'] ) : home_url( '/' ),
		'date' => wp_date( 'F j, Y' ),
		'time' => wp_date( 'g:i a T' ),
	);

	$attachments = wfs_lead_attachments();
	$body        = wfs_lead_body( $form, $data, $attachments, $meta );
	$subject     = wfs_form_label( $form ) . ': ' . $name;

	/* Se guarda antes de enviar: si el correo falla, el lead sigue estando. */
	$lead_id = wp_insert_post( array(
		'post_type'    => 'wfs_lead',
		'post_status'  => 'publish',
		'post_title'   => $subject,
		'post_content' => $body,
	) );

	$tracking = wfs_lead_tracking( $raw, $form, $meta );
	if ( $lead_id && ! is_wp_error( $lead_id ) ) {
		update_post_meta( $lead_id, '_wfs_tracking', wp_json_encode( $tracking ) );
	}

	wfs_push_lead_to_odoo( $form, $data, $meta, $attachments, $tracking, ( $lead_id && ! is_wp_error( $lead_id ) ) ? (int) $lead_id : 0 );

	$to      = wfs_lead_recipients();
	$primary = array_shift( $to );

	/* Sin "From:" personalizado: varios hosts rechazan remitentes que no
	   existen como buzon (no-reply@...) y el envio entero devuelve false.
	   Con el From por defecto de WordPress el servidor siempre se acepta a
	   si mismo, y el Reply-To sigue llevando al cliente. */
	$headers = array(
		'Content-Type: text/plain; charset=UTF-8',
		'Reply-To: ' . $name . ' <' . $email . '>',
	);
	foreach ( $to as $bcc ) { $headers[] = 'Bcc: ' . $bcc; }

	list( $sent, $error, $dropped ) = wfs_send_lead_mail( $primary, $subject, $body, $headers, $attachments );
	if ( $sent ) { update_option( 'wfs_last_mail_sent', gmdate( 'Y-m-d H:i' ) . ' UTC' ); }

	/* Confirmacion al cliente: independiente del correo interno; si falla no
	   afecta la respuesta (su solicitud ya esta guardada igual). */
	$lang    = isset( $raw['_lang'] ) ? sanitize_text_field( $raw['_lang'] ) : 'EN';
	$confirm = wfs_send_confirmation( $email, $name, $form, $lang );

	if ( $lead_id && ! is_wp_error( $lead_id ) ) {
		update_post_meta( $lead_id, '_wfs_confirm_sent', $confirm ? 'yes' : 'no' );
		update_post_meta( $lead_id, '_wfs_mail_sent', $sent ? 'yes' : 'no' );
		if ( $error ) { update_post_meta( $lead_id, '_wfs_mail_error', $error ); }
		if ( $dropped ) { update_post_meta( $lead_id, '_wfs_mail_dropped_attachment', 'yes' ); }
	}
	if ( $error ) {
		update_option( 'wfs_last_mail_error', gmdate( 'Y-m-d H:i' ) . ' UTC · ' . $error );
		error_log( 'WFS lead mail failed: ' . $error );
	}

	if ( ! $sent ) {
		/* El lead YA esta guardado, asi que al visitante se le confirma: hizo
		   su parte y asustarlo con un error de correo solo pierde ventas. El
		   fallo queda visible para el equipo en el panel (Leads -> columna
		   Correo, con el motivo exacto) y en "detail" para depurar desde la
		   pestana Network sin entrar al panel. */
		return new WP_REST_Response( array(
			'ok'     => true,
			'mail'   => 'failed',
			'via'    => wfs_smtp_configured() ? 'smtp' : 'default',
			'detail' => $error ? $error : 'wp_mail returned false without error detail',
		), 200 );
	}

	return new WP_REST_Response( array(
		'ok'      => true,
		'mail'    => 'sent',
		'via'     => wfs_smtp_configured() ? 'smtp' : 'default',
		'confirm' => $confirm ? 'sent' : 'failed',
	), 200 );
}

/** Campo en Ajustes → Escritura para cambiar los destinatarios sin tocar código. */
add_action( 'admin_init', function () {
	register_setting( 'writing', 'wfs_lead_recipients', array( 'type' => 'string', 'sanitize_callback' => 'sanitize_textarea_field' ) );
	add_settings_field( 'wfs_lead_recipients', 'Form lead recipients', function () {
		$value = get_option( 'wfs_lead_recipients' );
		if ( ! $value ) { $value = implode( "\n", wfs_lead_recipients() ); }
		echo '<textarea name="wfs_lead_recipients" rows="3" class="large-text code">' . esc_textarea( $value ) . '</textarea>';
		echo '<p class="description">One address per line. The first goes in To; the rest are Bcc.</p>';
	}, 'writing' );
} );

/* ─────────────────────────────────────────────────────────────────────────
   Diagnóstico en el panel: por qué no salió el correo.
   Sin esto, un fallo de entrega es invisible hasta que alguien reclama.
   ───────────────────────────────────────────────────────────────────────── */

/** Columna "Correo" en la lista de Leads. */
add_filter( 'manage_wfs_lead_posts_columns', function ( $cols ) {
	$cols['wfs_mail'] = 'Email';
	$cols['wfs_odoo'] = 'Odoo';
	return $cols;
} );

add_action( 'manage_wfs_lead_posts_custom_column', function ( $col, $post_id ) {
	if ( 'wfs_odoo' === $col ) {
		$status = get_post_meta( $post_id, '_wfs_odoo_status', true );
		if ( 'sent' === $status ) {
			echo '<span style="color:#046b33">Sent</span>';
		} elseif ( 'failed' === $status ) {
			echo '<strong style="color:#b32d2e">Failed</strong>';
			$err = get_post_meta( $post_id, '_wfs_odoo_error', true );
			if ( $err ) { echo '<br><small>' . esc_html( $err ) . '</small>'; }
		} else {
			echo '&mdash;';
		}
		return;
	}
	if ( 'wfs_mail' !== $col ) { return; }
	$sent = get_post_meta( $post_id, '_wfs_mail_sent', true );
	if ( 'yes' === $sent ) {
		echo '<span style="color:#046b33">Sent</span>';
		if ( get_post_meta( $post_id, '_wfs_mail_dropped_attachment', true ) ) {
			echo '<br><small>without the attachment</small>';
		}
		return;
	}
	$err = get_post_meta( $post_id, '_wfs_mail_error', true );
	echo '<strong style="color:#b32d2e">Failed</strong>';
	if ( $err ) { echo '<br><small>' . esc_html( $err ) . '</small>'; }
}, 10, 2 );

/** Aviso con el último error de entrega. */
add_action( 'admin_notices', function () {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$last = get_option( 'wfs_last_mail_error' );
	$ok   = get_option( 'wfs_last_mail_sent' );
	/* Solo si el ultimo fallo es mas reciente que el ultimo envio correcto.
	   Se muestra en todo el panel: en Leads nadie entra hasta que alguien
	   reclama, y asi se tardo cinco semanas en notar el fallo de 2026-09-14. */
	if ( ! $last || ( $ok && strcmp( substr( $ok, 0, 16 ), substr( $last, 0, 16 ) ) > 0 ) ) { return; }
	echo '<div class="notice notice-error"><p><strong>Form email notifications are failing.</strong><br>';
	echo esc_html( $last );
	echo '<br>Leads are still saved under <a href="' . esc_url( admin_url( 'edit.php?post_type=wfs_lead' ) ) . '">Leads</a>, and from there you can select them and use the bulk action "Resend email notification". ';
	echo 'To fix the root cause, renew the SMTP credentials (WFS_SMTP_USER / WFS_SMTP_PASS in wp-config.php).</p></div>';
} );

/* ─────────────────────────────────────────────────────────────────────────
   Reenvio desde el panel (2026-10-20). Cada lead guarda el correo completo
   en post_content, asi que se puede volver a mandar tal cual a los
   destinatarios actuales: accion en lote en Leads y enlace por fila.
   ───────────────────────────────────────────────────────────────────────── */
function wfs_resend_lead( $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post || 'wfs_lead' !== $post->post_type ) { return false; }
	$to      = wfs_lead_recipients();
	$primary = array_shift( $to );
	$headers = array( 'Content-Type: text/plain; charset=UTF-8' );
	foreach ( $to as $bcc ) { $headers[] = 'Bcc: ' . $bcc; }
	list( $sent, $error, $dropped ) = wfs_send_lead_mail( $primary, $post->post_title, $post->post_content, $headers, array() );
	update_post_meta( $post_id, '_wfs_mail_sent', $sent ? 'yes' : 'no' );
	if ( $sent ) {
		delete_post_meta( $post_id, '_wfs_mail_error' );
		update_post_meta( $post_id, '_wfs_mail_resent', gmdate( 'Y-m-d H:i' ) . ' UTC' );
		update_option( 'wfs_last_mail_sent', gmdate( 'Y-m-d H:i' ) . ' UTC' );
	} elseif ( $error ) {
		update_post_meta( $post_id, '_wfs_mail_error', $error );
		update_option( 'wfs_last_mail_error', gmdate( 'Y-m-d H:i' ) . ' UTC · ' . $error );
	}
	return $sent;
}

add_filter( 'bulk_actions-edit-wfs_lead', function ( $actions ) {
	$actions['wfs_resend'] = 'Resend email notification';
	return $actions;
} );

add_filter( 'handle_bulk_actions-edit-wfs_lead', function ( $redirect, $action, $ids ) {
	if ( 'wfs_resend' !== $action || ! current_user_can( 'edit_posts' ) ) { return $redirect; }
	$ok = 0;
	foreach ( $ids as $id ) { if ( wfs_resend_lead( (int) $id ) ) { $ok++; } }
	return add_query_arg( array( 'wfs_resent' => $ok, 'wfs_resend_total' => count( $ids ) ), remove_query_arg( array( 'wfs_resent', 'wfs_resend_total' ), $redirect ) );
}, 10, 3 );

add_filter( 'post_row_actions', function ( $actions, $post ) {
	if ( 'wfs_lead' !== $post->post_type ) { return $actions; }
	$url = wp_nonce_url( admin_url( 'admin-post.php?action=wfs_resend_lead&lead=' . $post->ID ), 'wfs_resend_' . $post->ID );
	$actions['wfs_resend'] = '<a href="' . esc_url( $url ) . '">Resend email</a>';
	return $actions;
}, 10, 2 );

add_action( 'admin_post_wfs_resend_lead', function () {
	$id = isset( $_GET['lead'] ) ? (int) $_GET['lead'] : 0;
	if ( ! $id || ! current_user_can( 'edit_posts' ) || ! wp_verify_nonce( isset( $_GET['_wpnonce'] ) ? $_GET['_wpnonce'] : '', 'wfs_resend_' . $id ) ) { wp_die( 'Not allowed.' ); }
	$ok = wfs_resend_lead( $id ) ? 1 : 0;
	wp_safe_redirect( add_query_arg( array( 'post_type' => 'wfs_lead', 'wfs_resent' => $ok, 'wfs_resend_total' => 1 ), admin_url( 'edit.php' ) ) );
	exit;
} );

add_action( 'admin_notices', function () {
	if ( ! isset( $_GET['wfs_resent'], $_GET['wfs_resend_total'] ) ) { return; }
	$ok = (int) $_GET['wfs_resent']; $total = (int) $_GET['wfs_resend_total'];
	$class = ( $ok === $total ) ? 'notice-success' : 'notice-warning';
	echo '<div class="notice ' . $class . ' is-dismissible"><p>Resent ' . $ok . ' of ' . $total . ' lead notification(s)';
	if ( $ok < $total ) { echo '. The ones that failed keep their error in the Email column.'; }
	echo '</p></div>';
} );

/* Salud del correo, para vigilarla desde fuera sin entrar al panel:
   GET /wp-json/wfs/v1/mail-health -> ultimo fallo y ultimo envio correcto. */
add_action( 'rest_api_init', function () {
	register_rest_route( 'wfs/v1', '/mail-health', array(
		'methods'             => 'GET',
		'callback'            => function () {
			$err = (string) get_option( 'wfs_last_mail_error' );
			$ok  = (string) get_option( 'wfs_last_mail_sent' );
			$failing = $err && ( ! $ok || strcmp( substr( $ok, 0, 16 ), substr( $err, 0, 16 ) ) <= 0 );
			return array( 'status' => $failing ? 'failing' : 'ok', 'last_error' => $err, 'last_sent' => $ok, 'smtp' => wfs_smtp_configured() );
		},
		'permission_callback' => '__return_true',
	) );
} );
