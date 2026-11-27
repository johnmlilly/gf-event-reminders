<?php
/**
 * Resolves a notification's "Send To" address(es) for an entry, without sending (used by Dry run).
 * Mirrors GF's own To-type handling: email, field, routing.
 */

defined( 'ABSPATH' ) || exit;

final class GFER_Recipients {

	public static function get( array $notification, array $form, array $entry ): string {
		$type = rgar( $notification, 'toType', 'email' );
		$to   = '';

		switch ( $type ) {
			case 'field':
				$field_id = rgar( $notification, 'toField' ) ?: rgar( $notification, 'to' );
				$to       = (string) rgar( $entry, (string) $field_id );
				break;

			case 'routing':
				$emails = array();
				foreach ( (array) rgar( $notification, 'routing' ) as $rule ) {
					$field = GFFormsModel::get_field( $form, rgar( $rule, 'fieldId' ) );
					if ( ! $field ) {
						continue;
					}
					$value = GFFormsModel::get_lead_field_value( $entry, $field );
					if ( GFFormsModel::is_value_match( $value, rgar( $rule, 'value' ), rgar( $rule, 'operator' ), $field, $rule, $form )
						&& ! GFFormsModel::is_field_hidden( $form, $field, array(), $entry ) ) {
						$emails[] = rgar( $rule, 'email' );
					}
				}
				$to = implode( ',', $emails );
				break;

			default:
				$to = (string) rgar( $notification, 'to' );
		}

		$to = GFCommon::replace_variables( $to, $form, $entry, false, false, false, 'text' );
		return trim( $to ) !== '' ? $to : __( '(no recipient)', 'gf-event-reminders' );
	}
}
