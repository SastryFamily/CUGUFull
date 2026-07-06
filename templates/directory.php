<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<?php
/* Variables available: $initial_html (string), $count (int) */
$org_types = [
    'Informal Volunteer Community',
    'Registered NGO',
    'Social Enterprise',
    'CSR Arm',
    'Other',
];
?>

<div class="cugu-directory" id="cugu-directory">

    <!-- ░ Controls ░ -->
    <div class="cugu-dir-controls">

        <div class="cugu-dir-search-wrap">
            <span class="cugu-dir-search-icon">🔍</span>
            <input
                type="search"
                id="cugu-dir-search"
                class="cugu-dir-search-input"
                placeholder="Search by organisation name or city / town / village…"
                autocomplete="off"
            >
        </div>

        <div class="cugu-dir-filter-row">
            <select id="cugu-dir-type" class="cugu-dir-select">
                <option value="">All Organisation Types</option>
                <?php foreach ( $org_types as $t ) : ?>
                <option value="<?php echo esc_attr( $t ); ?>"><?php echo esc_html( $t ); ?></option>
                <?php endforeach; ?>
            </select>

            <select id="cugu-dir-aof" class="cugu-dir-select">
                <option value="">All Areas of Focus</option>
                <?php foreach ( cugu_areas_of_focus_list() as $group => $items ) : ?>
                <optgroup label="<?php echo esc_attr( $group ); ?>">
                    <?php foreach ( $items as $item ) : ?>
                    <option value="<?php echo esc_attr( $item ); ?>"><?php echo esc_html( $item ); ?></option>
                    <?php endforeach; ?>
                </optgroup>
                <?php endforeach; ?>
            </select>

            <select id="cugu-dir-sort" class="cugu-dir-select">
                <option value="name">Sort: A → Z</option>
                <option value="newest">Sort: Newest First</option>
            </select>
        </div>

    </div><!-- /.cugu-dir-controls -->

    <!-- ░ Results meta ░ -->
    <div class="cugu-dir-meta">
        <span id="cugu-dir-count"><?php echo (int) $count; ?></span>
        organisation<?php echo $count !== 1 ? 's' : ''; ?> found
        <span class="cugu-dir-spinner" id="cugu-dir-spinner" style="display:none">⏳</span>
    </div>

    <!-- ░ Grid ░ -->
    <div class="cugu-dir-grid" id="cugu-dir-grid">
        <?php echo $initial_html; ?>
    </div>

</div><!-- /.cugu-directory -->
