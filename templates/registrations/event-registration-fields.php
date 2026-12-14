<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
$field_failure = $field_failure ?? array();
?>
<div class="ee-grid <?php echo $can_edit_fields ? 'ee-two-column' : ''; ?>">
    <section><h2><?php echo esc_html__( 'Registration fields', 'eventexpo' ); ?></h2>
        <p class="ee-muted ee-small"><?php echo esc_html__( 'Changes apply to future submissions. Existing answers are preserved.', 'eventexpo' ); ?></p>
        <?php if ( $registration_fields ) : ?><ul class="ee-field-list ee-builder-fields">
            <?php foreach ( $registration_fields as $field ) :
                $name = $field['name'];
                $failed_edit = ( $field_failure['name'] ?? '' ) === $name && 'edit' === ( $field_failure['action'] ?? '' );
                $edit = $failed_edit ? $field_failure['values'] : $field;
                $input_id = 'ee-edit-' . $name;
            ?>
            <li>
                <div class="ee-field-summary"><div><strong><?php echo esc_html( $field['label'] ); ?></strong><p class="ee-muted ee-small"><?php echo esc_html( b2b_display_label( $field['type'] ) ); ?></p></div><span class="ee-badge"><?php echo ! empty( $field['system'] ) ? __( 'System · Required', 'eventexpo' ) : ( ! empty( $field['required'] ) ? __( 'Required', 'eventexpo' ) : __( 'Optional', 'eventexpo' ) ); ?></span></div>
                <?php if ( $can_edit_fields ) : ?><div class="ee-field-controls">
                    <details class="ee-field-editor" <?php echo $failed_edit ? 'open' : ''; ?>>
                        <summary><?php echo esc_html__( 'Edit', 'eventexpo' ); ?> <span class="screen-reader-text"><?php echo esc_html( $field['label'] ); ?></span></summary>
                        <form method="post" action="#ee-registration-fields" class="ee-form">
                            <input type="hidden" name="b2b_field_nonce" value="<?php echo esc_attr( wp_create_nonce( 'b2b_registration_field_' . $event_id . '_edit_' . $name ) ); ?>">
                            <input type="hidden" name="b2b_field_action" value="edit">
                            <input type="hidden" name="field_name" value="<?php echo esc_attr( $name ); ?>">
                            <div class="ee-field"><label for="<?php echo esc_attr( $input_id ); ?>-label"><?php echo esc_html__( 'Field label', 'eventexpo' ); ?></label><input id="<?php echo esc_attr( $input_id ); ?>-label" name="field_label" value="<?php echo esc_attr( $edit['label'] ); ?>" required></div>
                            <div class="ee-field"><label for="<?php echo esc_attr( $input_id ); ?>-type"><?php echo esc_html__( 'Field type', 'eventexpo' ); ?></label><select id="<?php echo esc_attr( $input_id ); ?>-type" name="field_type" <?php disabled( ! empty( $field['system'] ) ); ?>><?php foreach ( array( 'text', 'email', 'number' ) as $type ) : ?><option value="<?php echo esc_attr( $type ); ?>" <?php selected( $edit['type'], $type ); ?>><?php echo esc_html( b2b_display_label( $type ) ); ?></option><?php endforeach; ?></select><?php if ( ! empty( $field['system'] ) ) : ?><input type="hidden" name="field_type" value="email"><?php endif; ?></div>
                            <label class="ee-check"><input type="checkbox" name="field_required" value="1" <?php checked( ! empty( $edit['required'] ) ); ?> <?php disabled( ! empty( $field['system'] ) ); ?>><?php echo esc_html__( 'Required', 'eventexpo' ); ?></label><?php if ( ! empty( $field['system'] ) ) : ?><input type="hidden" name="field_required" value="1"><p class="ee-muted ee-small"><?php echo esc_html__( 'System attendee email: label can be edited; type and required status are fixed.', 'eventexpo' ); ?></p><?php endif; ?>
                            <p class="ee-muted ee-small"><?php echo esc_html__( 'Type and required changes affect new submissions only. Historical answers keep their original values.', 'eventexpo' ); ?></p>
                            <button type="submit" class="ee-button"><?php echo esc_html__( 'Save field', 'eventexpo' ); ?></button>
                        </form>
                    </details>
                    <?php if ( empty( $field['system'] ) ) : ?><details class="ee-field-delete" <?php echo ( $field_failure['name'] ?? '' ) === $name && 'delete' === ( $field_failure['action'] ?? '' ) ? 'open' : ''; ?>>
                        <summary><?php echo esc_html__( 'Delete', 'eventexpo' ); ?> <span class="screen-reader-text"><?php echo esc_html( $field['label'] ); ?></span></summary>
                        <form method="post" action="#ee-registration-fields" class="ee-form">
                            <input type="hidden" name="b2b_field_nonce" value="<?php echo esc_attr( wp_create_nonce( 'b2b_registration_field_' . $event_id . '_delete_' . $name ) ); ?>">
                            <input type="hidden" name="b2b_field_action" value="delete">
                            <input type="hidden" name="field_name" value="<?php echo esc_attr( $name ); ?>">
                            <p><?php echo esc_html( sprintf( __( 'Remove “%s” from future registrations? Existing answers will remain available.', 'eventexpo' ), $field['label'] ) ); ?></p>
                            <label class="ee-check"><input type="checkbox" name="confirm_delete" value="1" required><?php echo esc_html__( 'I confirm deletion of this field.', 'eventexpo' ); ?></label>
                            <button type="submit" class="ee-button"><?php echo esc_html__( 'Delete field', 'eventexpo' ); ?></button>
                        </form>
                    </details><?php endif; ?>
                </div><?php endif; ?>
            </li>
            <?php endforeach; ?>
        </ul><?php else : ?><div class="ee-empty"><?php echo b2b_icon( 'plus' ); ?><h2><?php echo esc_html__( 'No fields yet', 'eventexpo' ); ?></h2><p><?php echo esc_html__( 'No registration fields have been added.', 'eventexpo' ); ?></p></div><?php endif; ?>
    </section>
    <?php if ( $can_edit_fields ) : $add = 'add' === ( $field_failure['action'] ?? '' ) ? $field_failure['values'] : array( 'label' => '', 'type' => 'text', 'required' => false ); ?>
    <aside class="ee-card"><h2><?php echo esc_html__( 'Add a field', 'eventexpo' ); ?></h2><form method="post" action="#ee-registration-fields" class="ee-form ee-builder-add">
        <input type="hidden" name="b2b_field_nonce" value="<?php echo esc_attr( wp_create_nonce( 'b2b_registration_field_' . $event_id . '_add_' ) ); ?>">
        <input type="hidden" name="b2b_field_action" value="add">
        <div class="ee-field"><label for="field_label"><?php echo esc_html__( 'Field label', 'eventexpo' ); ?> <span aria-hidden="true">*</span></label><input type="text" id="field_label" name="field_label" value="<?php echo esc_attr( $add['label'] ); ?>" required></div>
        <div class="ee-field"><label for="field_type"><?php echo esc_html__( 'Field type', 'eventexpo' ); ?></label><select id="field_type" name="field_type"><?php foreach ( array( 'text', 'email', 'number' ) as $type ) : ?><option value="<?php echo esc_attr( $type ); ?>" <?php selected( $add['type'], $type ); ?>><?php echo esc_html( b2b_display_label( $type ) ); ?></option><?php endforeach; ?></select></div>
        <label class="ee-check"><input type="checkbox" name="field_required" value="1" <?php checked( ! empty( $add['required'] ) ); ?>><?php echo esc_html__( 'Required', 'eventexpo' ); ?></label>
        <button class="ee-button" type="submit"><?php echo b2b_icon( 'plus' ); ?><?php echo esc_html__( 'Add field', 'eventexpo' ); ?></button>
    </form></aside>
    <?php endif; ?>
</div>
