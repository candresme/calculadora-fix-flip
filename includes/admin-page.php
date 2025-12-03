<?php
if (!defined('ABSPATH')) exit;

add_action('admin_menu', function () {
    add_menu_page(
        'Calculadora Fix & Flip',
        'Fix & Flip',
        'manage_options',
        'calculadora_fix_flip',
        'cff_admin_page',
        'dashicons-chart-line',
        80
    );
});

// AJAX para ver detalles
add_action('wp_ajax_cff_detalles', 'cff_admin_detalles');
// AJAX para PDF
add_action('wp_ajax_cff_pdf', 'cff_admin_generate_pdf');

// 🔍 Obtener detalles
function cff_admin_detalles() {
    global $wpdb;
    $table = $wpdb->prefix . 'calculadora_fix_flip';
    $id = intval($_POST['id']);
    $registro = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", $id));
    wp_send_json_success($registro);
}

// 📄 Generar PDF profesional
function cff_admin_generate_pdf() {
    if (!wp_verify_nonce($_POST['nonce'], 'cff_nonce')) {
        wp_send_json_error(['msg' => 'Error de seguridad']);
        return;
    }

    $data = $_POST['data'];
    
    // Usar la misma función de generación de PDF que el frontend
    $pdf_content = cff_generar_pdf_content_simple($data);
    
    if (!$pdf_content) {
        wp_send_json_error(['msg' => 'Error generando PDF']);
        return;
    }

    $upload_dir = wp_upload_dir();
    $filename = 'fix-flip-admin-' . time() . '.pdf';
    $file_path = $upload_dir['path'] . '/' . $filename;
    
    if (file_put_contents($file_path, $pdf_content)) {
        wp_send_json_success([
            'url' => $upload_dir['url'] . '/' . $filename,
            'filename' => $filename
        ]);
    } else {
        wp_send_json_error(['msg' => 'Error guardando PDF']);
    }
}

// ✅ Render Admin Page Mejorada
function cff_admin_page() {
    global $wpdb;
    $table = $wpdb->prefix . 'calculadora_fix_flip';

    wp_enqueue_style('wp-components');
    wp_enqueue_script('wp-api');

    // 🔥 Eliminar registro
    if (isset($_GET['eliminar'])) {
        $id = intval($_GET['eliminar']);
        if ($id > 0) {
            $borrado = $wpdb->delete($table, ['id' => $id]);
            if ($borrado !== false) {
                echo '<div class="notice notice-success is-dismissible"><p>✅ Registro eliminado correctamente.</p></div>';
            } else {
                echo '<div class="notice notice-error is-dismissible"><p>❌ Error al eliminar el registro.</p></div>';
            }
        }
    }

    // 📤 Exportar CSV
    if (isset($_GET['exportar']) && $_GET['exportar'] == 'csv') {
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="fix_flip_resultados.csv"');
        $output = fopen('php://output', 'w');
        fputcsv($output, ['ID', 'Fecha', 'Direccion', 'Ciudad', 'Estado', 'Zip', 'Correo', 'Telefono', 'Precio Inicial', 'Precio Final (ARV)', 'Porc. Descuento', 'Costos Remodelacion', 'Valor Descuento', 'Max Oferta', 'Diferencia', 'Costo Total', 'Ganancia Bruta', '% Ganancia', 'Estado']);

        $resultados = $wpdb->get_results("SELECT * FROM $table ORDER BY created_at DESC");
        foreach ($resultados as $r) {
            fputcsv($output, [
                $r->id,
                $r->created_at,
                $r->direccion,
                $r->ciudad,
                $r->estado_inmueble,
                $r->zip,
                $r->correo,
                $r->telefono,
                $r->precioInicial,
                $r->precioFinal,
                $r->porcentajeDescuento,
                $r->costosRemodelacion,
                $r->valorDescuento,
                $r->valorMaxOferta,
                $r->diferencia,
                $r->costoTotal,
                $r->ganancia,
                $r->porcentaje,
                $r->estado_resultado
            ]);
        }
        fclose($output);
        exit;
    }

    // 📊 Estadísticas
    $total_registros = $wpdb->get_var("SELECT COUNT(*) FROM $table");
    $viables = $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE estado_resultado = 'Negocio Viable'");
    $no_viables = $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE estado_resultado = 'Negocio no viable'");
    $revisar = $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE estado_resultado LIKE '%disminuir%'");
    
    // Filtros
    $filtro_resultado = isset($_GET['resultado']) ? sanitize_text_field($_GET['resultado']) : '';
    $filtro_fecha = isset($_GET['fecha']) ? sanitize_text_field($_GET['fecha']) : '';
    $filtro_busqueda = isset($_GET['busqueda']) ? sanitize_text_field($_GET['busqueda']) : '';
    
    $query = "SELECT * FROM $table WHERE 1=1";
    if ($filtro_resultado) $query .= $wpdb->prepare(" AND estado_resultado = %s", $filtro_resultado);
    if ($filtro_fecha) $query .= $wpdb->prepare(" AND DATE(created_at) = %s", $filtro_fecha);
    if ($filtro_busqueda) {
        $query .= $wpdb->prepare(" AND (direccion LIKE %s OR correo LIKE %s OR ciudad LIKE %s)", 
            '%' . $wpdb->esc_like($filtro_busqueda) . '%',
            '%' . $wpdb->esc_like($filtro_busqueda) . '%',
            '%' . $wpdb->esc_like($filtro_busqueda) . '%'
        );
    }
    $query .= " ORDER BY created_at DESC";
    $resultados = $wpdb->get_results($query);
    ?>
    
    <div class="wrap">
        <div class="cff-admin-header">
            <h1>
                <span class="dashicons dashicons-chart-line"></span>
                Resultados Calculadora Fix & Flip
            </h1>
            <div class="cff-admin-actions">
                <a href="?page=calculadora_fix_flip&exportar=csv" class="button button-primary">
                    <span class="dashicons dashicons-download"></span>
                    Exportar CSV
                </a>
            </div>
        </div>

        <!-- 📊 PANEL DE ESTADÍSTICAS -->
        <div class="cff-stats-grid">
            <div class="cff-stat-card total">
                <div class="cff-stat-icon">
                    <span class="dashicons dashicons-database"></span>
                </div>
                <div class="cff-stat-content">
                    <h3><?php echo number_format($total_registros); ?></h3>
                    <p>Total Registros</p>
                </div>
            </div>
            
            <div class="cff-stat-card success">
                <div class="cff-stat-icon">
                    <span class="dashicons dashicons-yes-alt"></span>
                </div>
                <div class="cff-stat-content">
                    <h3><?php echo number_format($viables); ?></h3>
                    <p>Negocios Viables</p>
                </div>
            </div>
            
            <div class="cff-stat-card warning">
                <div class="cff-stat-icon">
                    <span class="dashicons dashicons-warning"></span>
                </div>
                <div class="cff-stat-content">
                    <h3><?php echo number_format($revisar); ?></h3>
                    <p>Por Revisar</p>
                </div>
            </div>
            
            <div class="cff-stat-card danger">
                <div class="cff-stat-icon">
                    <span class="dashicons dashicons-dismiss"></span>
                </div>
                <div class="cff-stat-content">
                    <h3><?php echo number_format($no_viables); ?></h3>
                    <p>No Viables</p>
                </div>
            </div>
        </div>

        <!-- 🔍 FILTROS AVANZADOS -->
        <div class="cff-filters-card">
            <h3>Filtros Avanzados</h3>
            <form method="get" class="cff-filters-form">
                <input type="hidden" name="page" value="calculadora_fix_flip">
                
                <div class="cff-filter-row">
                    <div class="cff-filter-group">
                        <label for="busqueda">Búsqueda</label>
                        <input type="text" id="busqueda" name="busqueda" value="<?= esc_attr($filtro_busqueda) ?>" 
                               placeholder="Dirección, correo o ciudad...">
                    </div>
                    
                    <div class="cff-filter-group">
                        <label for="resultado">Estado</label>
                        <select id="resultado" name="resultado">
                            <option value="">Todos los estados</option>
                            <option value="Negocio Viable" <?= selected($filtro_resultado, 'Negocio Viable', false); ?>>Negocio Viable</option>
                            <option value="Para que el negocio sea viable se requiere disminuir el precio de compra inicial" <?= selected($filtro_resultado, 'Para que el negocio sea viable se requiere disminuir el precio de compra inicial', false); ?>>Por Revisar</option>
                            <option value="Negocio no viable" <?= selected($filtro_resultado, 'Negocio no viable', false); ?>>No viable</option>
                        </select>
                    </div>
                    
                    <div class="cff-filter-group">
                        <label for="fecha">Fecha</label>
                        <input type="date" id="fecha" name="fecha" value="<?= esc_attr($filtro_fecha) ?>">
                    </div>
                </div>
                
                <div class="cff-filter-actions">
                    <button type="submit" class="button button-primary">
                        <span class="dashicons dashicons-filter"></span>
                        Aplicar Filtros
                    </button>
                    <a href="?page=calculadora_fix_flip" class="button">
                        <span class="dashicons dashicons-update"></span>
                        Limpiar
                    </a>
                    
                    <?php if ($filtro_resultado || $filtro_fecha || $filtro_busqueda): ?>
                        <span class="cff-active-filters">
                            Filtros activos: 
                            <?php 
                            $filtros_activos = [];
                            if ($filtro_resultado) $filtros_activos[] = "Estado: $filtro_resultado";
                            if ($filtro_fecha) $filtros_activos[] = "Fecha: $filtro_fecha";
                            if ($filtro_busqueda) $filtros_activos[] = "Búsqueda: $filtro_busqueda";
                            echo implode(', ', $filtros_activos);
                            ?>
                        </span>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- 📋 TABLA MEJORADA -->
        <div class="cff-table-card">
            <div class="cff-table-header">
                <h3>Registros (<?php echo number_format(count($resultados)); ?>)</h3>
                <div class="cff-table-actions">
                    <span class="cff-table-info">
                        Mostrando <?php echo number_format(count($resultados)); ?> de <?php echo number_format($total_registros); ?> registros
                    </span>
                </div>
            </div>

            <div class="table-responsive">
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th width="120">Fecha</th>
                            <th>Dirección</th>
                            <th>Correo</th>
                            <th width="100">Precio Inicial</th>
                            <th width="100">ARV</th>
                            <th width="100">Ganancia</th>
                            <th width="140">Estado</th>
                            <th width="150" class="text-center">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($resultados): foreach ($resultados as $r): 
                            $estado_class = '';
                            if ($r->estado_resultado === 'Negocio Viable') $estado_class = 'status-viable';
                            elseif (strpos($r->estado_resultado, 'disminuir') !== false) $estado_class = 'status-revisar';
                            else $estado_class = 'status-no-viable';
                        ?>
                            <tr>
                                <td>
                                    <div class="cff-date">
                                        <strong><?= date('d/m/Y', strtotime($r->created_at)) ?></strong>
                                        <small><?= date('H:i', strtotime($r->created_at)) ?></small>
                                    </div>
                                </td>
                                <td>
                                    <div class="cff-address">
                                        <strong><?= esc_html($r->direccion ?: 'N/A') ?></strong>
                                        <?php if ($r->ciudad): ?>
                                            <br><small><?= esc_html($r->ciudad) ?>, <?= esc_html($r->estado_inmueble) ?> <?= esc_html($r->zip) ?></small>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($r->correo): ?>
                                        <a href="mailto:<?= esc_attr($r->correo) ?>" class="cff-email">
                                            <?= esc_html($r->correo) ?>
                                        </a>
                                        <?php if ($r->telefono): ?>
                                            <br><small>📞 <?= esc_html($r->telefono) ?></small>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="cff-no-data">No proporcionado</span>
                                    <?php endif; ?>
                                </td>
                                <td class="cff-price">$<?= number_format($r->precioInicial, 0) ?></td>
                                <td class="cff-price">$<?= number_format($r->precioFinal, 0) ?></td>
                                <td class="cff-profit <?= $r->ganancia >= 0 ? 'positive' : 'negative' ?>">
                                    $<?= number_format($r->ganancia, 0) ?>
                                </td>
                                <td>
                                    <span class="cff-status-badge <?= $estado_class ?>">
                                        <?= esc_html($r->estado_resultado) ?>
                                    </span>
                                </td>
                                <td class="cff-actions">
                                    <button class="button cff-btn-details" data-id="<?= esc_attr($r->id) ?>">
                                        <span class="dashicons dashicons-visibility"></span>
                                        Detalles
                                    </button>
                                    <a href="?page=calculadora_fix_flip&eliminar=<?= esc_attr($r->id) ?>" 
                                       class="button cff-btn-delete" 
                                       onclick="return confirm('¿Estás seguro de que deseas eliminar este registro? Esta acción no se puede deshacer.')">
                                        <span class="dashicons dashicons-trash"></span>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; else: ?>
                            <tr>
                                <td colspan="8" class="text-center">
                                    <div class="cff-empty-state">
                                        <span class="dashicons dashicons-database"></span>
                                        <h4>No se encontraron registros</h4>
                                        <p><?php echo $filtro_resultado || $filtro_fecha || $filtro_busqueda ? 'Intenta ajustar los filtros' : 'Los registros aparecerán aquí cuando los usuarios utilicen la calculadora'; ?></p>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- 🎨 MODAL PROFESIONAL -->
    <div id="cffModal" class="cff-modal">
        <div class="cff-modal-overlay"></div>
        <div class="cff-modal-container">
            <div class="cff-modal-header">
                <h2>
                    <span class="dashicons dashicons-analytics"></span>
                    Detalles del Análisis
                </h2>
                <button class="cff-modal-close" id="cerrarModal">
                    <span class="dashicons dashicons-no-alt"></span>
                </button>
            </div>
            
            <div class="cff-modal-body">
                <div id="detalleContenido" class="cff-details-loading">
                    <div class="cff-loading-spinner"></div>
                    <p>Cargando detalles del registro...</p>
                </div>
            </div>
            
            <div class="cff-modal-footer">
                <button id="generarPDF" class="button button-primary cff-btn-pdf" disabled>
                    <span class="dashicons dashicons-pdf"></span>
                    Descargar PDF
                </button>
                <button class="button cff-btn-close">Cerrar</button>
            </div>
        </div>
    </div>

    <style>
    /* 🎨 ESTILOS PROFESIONALES CORREGIDOS */
    .cff-admin-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin: 0 0 20px 0;
        padding: 0 0 15px 0;
        border-bottom: 1px solid #ccd0d4;
    }
    
    .cff-admin-header h1 {
        display: flex;
        align-items: center;
        gap: 10px;
        color: #1d2327;
        margin: 0;
        font-size: 23px;
        font-weight: 400;
    }
    
    .cff-stats-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: 15px;
        margin: 0 0 25px 0;
    }
    
    .cff-stat-card {
        background: white;
        border-radius: 6px;
        padding: 20px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        display: flex;
        align-items: center;
        gap: 15px;
        border-left: 4px solid #0073aa;
    }
    
    .cff-stat-card.total { border-left-color: #0073aa; }
    .cff-stat-card.success { border-left-color: #46b450; }
    .cff-stat-card.warning { border-left-color: #ffb900; }
    .cff-stat-card.danger { border-left-color: #dc3232; }
    
    .cff-stat-icon {
        width: 48px;
        height: 48px;
        border-radius: 6px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 20px;
        color: white;
    }
    
    .cff-stat-card.total .cff-stat-icon { background: #0073aa; }
    .cff-stat-card.success .cff-stat-icon { background: #46b450; }
    .cff-stat-card.warning .cff-stat-icon { background: #ffb900; }
    .cff-stat-card.danger .cff-stat-icon { background: #dc3232; }
    
    .cff-stat-content h3 {
        margin: 0 0 5px 0;
        font-size: 24px;
        font-weight: 600;
        color: #1d2327;
        line-height: 1;
    }
    
    .cff-stat-content p {
        margin: 0;
        color: #646970;
        font-size: 13px;
        line-height: 1.3;
    }
    
    .cff-filters-card,
    .cff-table-card {
        background: white;
        border-radius: 6px;
        padding: 20px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        margin: 0 0 20px 0;
        border: 1px solid #ccd0d4;
    }
    
    .cff-filters-card h3,
    .cff-table-card h3 {
        margin: 0 0 15px 0;
        color: #1d2327;
        font-size: 16px;
        font-weight: 600;
        padding: 0;
    }
    
    .cff-filter-row {
        display: grid;
        grid-template-columns: 2fr 1fr 1fr;
        gap: 12px;
        margin: 0 0 15px 0;
    }
    
    .cff-filter-group {
        display: flex;
        flex-direction: column;
        gap: 5px;
    }
    
    .cff-filter-group label {
        font-weight: 600;
        color: #1d2327;
        font-size: 13px;
        margin: 0;
    }
    
    .cff-filter-group input,
    .cff-filter-group select {
        width: 100%;
        margin: 0;
    }
    
    .cff-filter-actions {
        display: flex;
        align-items: center;
        gap: 12px;
        flex-wrap: wrap;
    }
    
    .cff-active-filters {
        background: #f0f6fc;
        border: 1px solid #c5d9f1;
        border-radius: 3px;
        padding: 6px 10px;
        font-size: 12px;
        color: #005a87;
        line-height: 1.3;
    }
    
    .cff-table-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin: 0 0 15px 0;
    }
    
    .cff-table-info {
        color: #646970;
        font-size: 13px;
    }
    
    .table-responsive {
        overflow-x: auto;
        margin: 0;
    }
    
    .cff-date {
        line-height: 1.3;
    }
    
    .cff-date strong {
        display: block;
        font-size: 13px;
    }
    
    .cff-date small {
        color: #646970;
        font-size: 11px;
    }
    
    .cff-address {
        line-height: 1.3;
    }
    
    .cff-address strong {
        display: block;
        font-size: 13px;
    }
    
    .cff-address small {
        color: #646970;
        font-size: 11px;
    }
    
    .cff-email {
        color: #0073aa;
        text-decoration: none;
        font-size: 13px;
    }
    
    .cff-email:hover {
        color: #005a87;
    }
    
    .cff-no-data {
        color: #8c8f94;
        font-style: italic;
        font-size: 13px;
    }
    
    .cff-price {
        font-weight: 600;
        color: #1d2327;
        font-size: 13px;
    }
    
    .cff-profit.positive {
        color: #46b450;
        font-weight: 600;
        font-size: 13px;
    }
    
    .cff-profit.negative {
        color: #dc3232;
        font-weight: 600;
        font-size: 13px;
    }
    
    .cff-status-badge {
        display: inline-block;
        padding: 4px 8px;
        border-radius: 10px;
        font-size: 11px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.3px;
        line-height: 1;
    }
    
    .status-viable {
        background: #d4edda;
        color: #155724;
    }
    
    .status-revisar {
        background: #fff3cd;
        color: #856404;
    }
    
    .status-no-viable {
        background: #f8d7da;
        color: #721c24;
    }
    
    .cff-actions {
        display: flex;
        gap: 5px;
        justify-content: center;
    }
    
    .cff-btn-details {
        display: flex;
        align-items: center;
        gap: 4px;
        font-size: 12px;
        padding: 4px 8px;
        height: auto;
    }
    
    .cff-btn-delete {
        color: #dc3232;
        border-color: #dc3232;
        padding: 4px 6px;
        height: auto;
    }
    
    .cff-btn-delete:hover {
        background: #dc3232;
        color: white;
    }
    
    .cff-empty-state {
        text-align: center;
        padding: 30px 20px;
        color: #646970;
    }
    
    .cff-empty-state .dashicons {
        font-size: 40px;
        width: 40px;
        height: 40px;
        margin: 0 0 10px 0;
        color: #a7aaad;
    }
    
    .cff-empty-state h4 {
        margin: 0 0 8px 0;
        color: #646970;
        font-size: 16px;
    }
    
    .cff-empty-state p {
        margin: 0;
        font-size: 13px;
    }
    
    /* 🎨 MODAL PROFESIONAL */
    .cff-modal {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        z-index: 99999;
    }
    
    .cff-modal-overlay {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0,0,0,0.7);
    }
    
    .cff-modal-container {
        position: relative;
        background: white;
        margin: 5% auto;
        width: 90%;
        max-width: 800px;
        max-height: 85vh;
        border-radius: 6px;
        box-shadow: 0 5px 15px rgba(0,0,0,0.3);
        display: flex;
        flex-direction: column;
    }
    
    .cff-modal-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 20px;
        border-bottom: 1px solid #ccd0d4;
        background: #f8f9fa;
        border-radius: 6px 6px 0 0;
    }
    
    .cff-modal-header h2 {
        margin: 0;
        display: flex;
        align-items: center;
        gap: 8px;
        color: #1d2327;
        font-size: 18px;
        font-weight: 600;
    }
    
    .cff-modal-close {
        background: none;
        border: none;
        font-size: 16px;
        cursor: pointer;
        color: #646970;
        padding: 5px;
        border-radius: 3px;
        width: 30px;
        height: 30px;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    
    .cff-modal-close:hover {
        background: #dc3232;
        color: white;
    }
    
    .cff-modal-body {
        flex: 1;
        overflow-y: auto;
        padding: 20px;
        max-height: calc(85vh - 140px);
    }
    
    .cff-modal-footer {
        padding: 15px 20px;
        border-top: 1px solid #ccd0d4;
        background: #f8f9fa;
        border-radius: 0 0 6px 6px;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }
    
    .cff-details-loading {
        text-align: center;
        padding: 40px 20px;
    }
    
    .cff-loading-spinner {
        border: 3px solid #f3f3f3;
        border-top: 3px solid #0073aa;
        border-radius: 50%;
        width: 30px;
        height: 30px;
        animation: cff-spin 1s linear infinite;
        margin: 0 auto 15px;
    }
    
    @keyframes cff-spin {
        0% { transform: rotate(0deg); }
        100% { transform: rotate(360deg); }
    }
    
    .cff-btn-pdf {
        display: flex;
        align-items: center;
        gap: 5px;
    }
    
    /* 📊 ESTILOS PARA DETALLES */
    .cff-details-content {
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
    }
    
    .cff-details-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 15px;
        margin: 0 0 20px 0;
    }
    
    .cff-details-card {
        background: white;
        border: 1px solid #ddd;
        border-radius: 4px;
        overflow: hidden;
    }
    
    .cff-details-card-header {
        background: #f8f9fa;
        padding: 12px 15px;
        border-bottom: 1px solid #ddd;
        font-weight: 600;
        font-size: 14px;
        display: flex;
        align-items: center;
        gap: 5px;
    }
    
    .cff-details-card-body {
        padding: 15px;
    }
    
    .cff-details-card-body p {
        margin: 0 0 10px 0;
        font-size: 13px;
        line-height: 1.4;
    }
    
    .cff-details-card-body p:last-child {
        margin-bottom: 0;
    }
    
    .cff-details-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 13px;
    }
    
    .cff-details-table td {
        padding: 8px;
        border-bottom: 1px solid #eee;
        vertical-align: top;
    }
    
    .cff-details-table tr:last-child td {
        border-bottom: none;
    }
    
    .cff-details-status {
        padding: 12px 15px;
        border-radius: 4px;
        text-align: center;
        font-weight: 600;
        margin: 15px 0;
        font-size: 14px;
    }
    
    .status-success { background: #d4edda; color: #155724; }
    .status-warning { background: #fff3cd; color: #856404; }
    .status-danger { background: #f8d7da; color: #721c24; }
    
    .text-center {
        text-align: center;
    }
    
    @media (max-width: 768px) {
        .cff-filter-row {
            grid-template-columns: 1fr;
        }
        
        .cff-details-grid {
            grid-template-columns: 1fr;
        }
        
        .cff-modal-container {
            width: 95%;
            margin: 2% auto;
        }
        
        .cff-stats-grid {
            grid-template-columns: 1fr;
        }
        
        .cff-admin-header {
            flex-direction: column;
            gap: 15px;
            align-items: flex-start;
        }
        
        .cff-table-header {
            flex-direction: column;
            gap: 10px;
            align-items: flex-start;
        }
    }
    </style>

    <script>
    jQuery(document).ready(function($){
        // Modal functionality
        $(".cff-btn-details").on("click", function(){
            let id = $(this).data("id");
            $("#cffModal").fadeIn();
            $("#detalleContenido").html(`
                <div class="cff-details-loading">
                    <div class="cff-loading-spinner"></div>
                    <p>Cargando detalles del registro...</p>
                </div>
            `);
            $("#generarPDF").prop('disabled', true);
            
            $.post(ajaxurl, { 
                action: "cff_detalles", 
                id: id 
            }, function(res){
                if(res.success){
                    let d = res.data;
                    let estadoClass = '';
                    if (d.estado_resultado === 'Negocio Viable') estadoClass = 'status-success';
                    else if (d.estado_resultado.includes('disminuir')) estadoClass = 'status-warning';
                    else estadoClass = 'status-danger';
                    
                    let html = `
                        <div class="cff-details-content">
                            <div class="cff-details-grid">
                                <div class="cff-details-card">
                                    <div class="cff-details-card-header">
                                        <span class="dashicons dashicons-location"></span>
                                        Información del Inmueble
                                    </div>
                                    <div class="cff-details-card-body">
                                        <p><strong>Dirección:</strong><br>${d.direccion || 'N/A'}</p>
                                        <p><strong>Ciudad:</strong> ${d.ciudad || 'N/A'}</p>
                                        <p><strong>Estado:</strong> ${d.estado_inmueble || 'N/A'}</p>
                                        <p><strong>ZIP:</strong> ${d.zip || 'N/A'}</p>
                                    </div>
                                </div>
                                
                                <div class="cff-details-card">
                                    <div class="cff-details-card-header">
                                        <span class="dashicons dashicons-admin-users"></span>
                                        Información de Contacto
                                    </div>
                                    <div class="cff-details-card-body">
                                        <p><strong>Correo:</strong><br>${d.correo || 'No proporcionado'}</p>
                                        <p><strong>Teléfono:</strong><br>${d.telefono || 'No proporcionado'}</p>
                                        <p><strong>Fecha:</strong><br>${d.created_at}</p>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="cff-details-card">
                                <div class="cff-details-card-header">
                                    <span class="dashicons dashicons-chart-area"></span>
                                    Resultados del Análisis
                                </div>
                                <div class="cff-details-card-body">
                                    <table class="cff-details-table">
                                        <tr>
                                            <td><strong>Precio Inicial:</strong></td>
                                            <td>$${Number(d.precioInicial).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                                        </tr>
                                        <tr>
                                            <td><strong>ARV (After Repair Value):</strong></td>
                                            <td>$${Number(d.precioFinal).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Porcentaje de Descuento:</strong></td>
                                            <td>${(d.porcentajeDescuento * 100).toFixed(1)}%</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Costos de Remodelación:</strong></td>
                                            <td>$${Number(d.costosRemodelacion).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Valor del Descuento:</strong></td>
                                            <td>$${Number(d.valorDescuento).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Máxima Oferta Recomendada:</strong></td>
                                            <td>$${Number(d.valorMaxOferta).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Diferencia:</strong></td>
                                            <td>$${Number(d.diferencia).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Costo Total del Proyecto:</strong></td>
                                            <td>$${Number(d.costoTotal).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Ganancia Bruta Estimada:</strong></td>
                                            <td>$${Number(d.ganancia).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Porcentaje de Ganancia:</strong></td>
                                            <td>${Number(d.porcentaje).toFixed(1)}%</td>
                                        </tr>
                                    </table>
                                </div>
                            </div>
                            
                            <div class="cff-details-status ${estadoClass}">
                                ${d.estado_resultado}
                            </div>
                        </div>
                    `;
                    $("#detalleContenido").html(html);
                    $("#generarPDF").prop('disabled', false);
                    
                    // Configurar generación de PDF
                    $("#generarPDF").off().on("click", function(){
                        let $btn = $(this);
                        let originalText = $btn.html();
                        $btn.html('<span class="dashicons dashicons-update"></span> Generando PDF...').prop('disabled', true);
                        
                        // Preparar datos para el PDF
                        let pdfData = {
                            direccion: d.direccion || '',
                            ciudad: d.ciudad || '',
                            estado_inmueble: d.estado_inmueble || '',
                            zip: d.zip || '',
                            correo: d.correo || '',
                            telefono: d.telefono || '',
                            arv: d.precioFinal,
                            maxOferta: d.valorMaxOferta,
                            costos: d.costosRemodelacion,
                            costoTotal: d.costoTotal,
                            ganancia: d.ganancia,
                            porcentajeGanancia: d.porcentaje,
                            textoEstado: d.estado_resultado
                        };
                        
                        $.post(ajaxurl, {
                            action: "cff_pdf",
                            nonce: '<?php echo wp_create_nonce('cff_nonce'); ?>',
                            data: pdfData
                        }, function(r){
                            if(r.success){
                                window.open(r.data.url, "_blank");
                                $btn.html(originalText).prop('disabled', false);
                            } else {
                                alert('Error generando PDF: ' + (r.data?.msg || 'Error desconocido'));
                                $btn.html(originalText).prop('disabled', false);
                            }
                        }).fail(function(){
                            alert('Error de conexión al generar PDF');
                            $btn.html(originalText).prop('disabled', false);
                        });
                    });
                } else {
                    $("#detalleContenido").html('<div class="error"><p>Error al cargar los detalles del registro.</p></div>');
                }
            }).fail(function(){
                $("#detalleContenido").html('<div class="error"><p>Error de conexión al cargar los detalles.</p></div>');
            });
        });
        
        $("#cerrarModal, .cff-modal-overlay, .cff-btn-close").on("click", function(){
            $("#cffModal").fadeOut();
        });
        
        // Evitar que el modal se cierre al hacer click dentro del contenido
        $(".cff-modal-container").on("click", function(e){
            e.stopPropagation();
        });
    });
    </script>
    <?php
}