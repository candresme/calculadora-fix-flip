<?php
if (!defined('ABSPATH')) exit;

// ===============================
// LOCALIZAR SCRIPT
// ===============================
function cff_localize_script() {
    wp_localize_script('tu-script-js', 'cff_ajax', [
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('cff_nonce')
    ]);
}
add_action('wp_enqueue_scripts', 'cff_localize_script');

// ===============================
// GUARDAR DATOS EN LA BASE DE DATOS - CORREGIDO
// ===============================
add_action("wp_ajax_cff_guardar", "cff_guardar");
add_action("wp_ajax_nopriv_cff_guardar", "cff_guardar");

function cff_guardar() {
    // Verificar nonce
    if (!wp_verify_nonce($_POST['nonce'], 'cff_nonce')) {
        wp_send_json_error(['msg' => 'Error de seguridad: Nonce inválido']);
        return;
    }

    global $wpdb;
    $table = $wpdb->prefix . 'calculadora_fix_flip';

    // Validar que los datos requeridos existan
    if (empty($_POST['precioInicial']) || empty($_POST['arv'])) {
        wp_send_json_error(['msg' => 'Datos incompletos']);
        return;
    }

    // Obtener textoEstado del POST
    $textoEstado = sanitize_text_field($_POST['textoEstado'] ?? '');

    // Preparar datos para inserción
    $datos = [
        'direccion'            => sanitize_text_field($_POST['direccion'] ?? ''),
        'ciudad'               => sanitize_text_field($_POST['ciudad'] ?? ''),
        'estado_inmueble'      => sanitize_text_field($_POST['estado_inmueble'] ?? ''),
        'zip'                  => sanitize_text_field($_POST['zip'] ?? ''),
        'correo'               => sanitize_email($_POST['correo'] ?? ''),
        'telefono'             => sanitize_text_field($_POST['telefono'] ?? ''),

        // Datos principales del cálculo
        'precioInicial'        => floatval($_POST['precioInicial'] ?? 0),
        'precioFinal'          => floatval($_POST['arv'] ?? 0),
        'porcentajeDescuento'  => floatval($_POST['porcentaje'] ?? 0),
        'costosRemodelacion'   => floatval($_POST['costos'] ?? 0),
        
        // Resultados calculados
        'valorDescuento'       => floatval($_POST['valorDescuento'] ?? 0),
        'valorMaxOferta'       => floatval($_POST['maxOferta'] ?? 0),
        'diferencia'           => floatval($_POST['diferencia'] ?? 0),
        'posibleARV'           => floatval($_POST['arv'] ?? 0),
        'costoTotal'           => floatval($_POST['costoTotal'] ?? 0),
        'ganancia'             => floatval($_POST['ganancia'] ?? 0),
        'porcentaje'           => floatval($_POST['porcentajeGanancia'] ?? 0),
        'estado_resultado'     => $textoEstado,
        'resultado'            => substr($textoEstado, 0, 100)
    ];

    // Intentar la inserción
    $resultado = $wpdb->insert($table, $datos);

    if ($resultado === false) {
        $error_msg = 'Error al guardar en BD CFF: ' . $wpdb->last_error;
        error_log($error_msg);
        wp_send_json_error(['msg' => $error_msg]);
    } else {
        $id_insertado = $wpdb->insert_id;
        error_log('✅ CFF - Registro guardado exitosamente. ID: ' . $id_insertado);
        wp_send_json_success([
            'msg' => 'Datos guardados correctamente', 
            'id' => $id_insertado
        ]);
    }
}


// ===============================
// FUNCIÓN DE GENERACIÓN DE PDF - VERSIÓN SIMPLIFICADA
// ===============================
if (!function_exists('cff_generar_pdf_content_simple')) {
    function cff_generar_pdf_content_simple($data) {
        error_log("📄 CFF PDF - Starting PDF generation with data keys: " . implode(', ', array_keys($data)));
        
        // Verificar si mPDF está disponible
        $mpdfPath = defined('CFF_PATH') ? CFF_PATH . 'vendor/autoload.php' : '';
        
        if (!$mpdfPath || !file_exists($mpdfPath)) {
            error_log("❌ CFF PDF - mPDF not found at: " . $mpdfPath);
            error_log("❌ CFF PDF - CFF_PATH constant: " . (defined('CFF_PATH') ? CFF_PATH : 'NOT DEFINED'));
            
            // Intentar rutas alternativas
            $possible_paths = [
                plugin_dir_path(__FILE__) . 'vendor/autoload.php',
                WP_PLUGIN_DIR . '/calculadora-fix-flip/vendor/autoload.php',
                get_template_directory() . '/vendor/autoload.php',
            ];
            
            foreach ($possible_paths as $path) {
                if (file_exists($path)) {
                    $mpdfPath = $path;
                    error_log("✅ CFF PDF - Found mPDF at alternative path: " . $path);
                    break;
                }
            }
            
            if (!file_exists($mpdfPath)) {
                error_log("❌ CFF PDF - mPDF not found in any path");
                return false;
            }
        }
        
        try {
            error_log("✅ CFF PDF - Loading mPDF from: " . $mpdfPath);
            require_once $mpdfPath;
            
            // Crear directorio temporal
            $tempDir = sys_get_temp_dir() . '/mpdf_' . md5(__FILE__);
            if (!is_dir($tempDir)) {
                mkdir($tempDir, 0755, true);
            }
            
            // Configuración simple de mPDF
            $mpdf_config = [
                'tempDir' => $tempDir,
                'mode' => 'utf-8',
                'format' => 'A4',
                'margin_left' => 15,
                'margin_right' => 15,
                'margin_top' => 15,
                'margin_bottom' => 15,
                'default_font' => 'dejavusans'
            ];
            
            error_log("✅ CFF PDF - Creating mPDF instance...");
            $mpdf = new \Mpdf\Mpdf($mpdf_config);
            
            // HTML simple para el PDF
            $html = '
                <html>
                <style>
                    body { 
                        font-family: DejaVu Sans, sans-serif; 
                        color: #212529;
                        line-height: 1.5;
                        font-size: 12px;
                    }
                    .container {
                        width: 100%;
                        padding-right: 15px;
                        padding-left: 15px;
                        margin-right: auto;
                        margin-left: auto;
                    }
                    .text-center {
                        text-align: center !important;
                    }
                    .mb-4 {
                        margin-bottom: 1.5rem !important;
                    }
                    .card {
                        position: relative;
                        display: flex;
                        flex-direction: column;
                        min-width: 0;
                        word-wrap: break-word;
                        background-color: #fff;
                        background-clip: border-box;
                        border: 1px solid rgba(0, 0, 0, 0.125);
                        border-radius: 0.375rem;
                        margin-bottom: 20px;
                    }
                    .card-header {
                        padding: 0.75rem 1rem;
                        margin-bottom: 0;
                        background-color: rgba(0, 0, 0, 0.03);
                        border-bottom: 1px solid rgba(0, 0, 0, 0.125);
                        font-weight: 600;
                        font-size: 1.1em;
                    }
                    .card-body {
                        flex: 1 1 auto;
                        padding: 1.25rem;
                    }
                    .table {
                        width: 100%;
                        margin-bottom: 1rem;
                        color: #212529;
                        border-collapse: collapse;
                    }
                    .table th,
                    .table td {
                        padding: 0.75rem;
                        vertical-align: top;
                        border-top: 1px solid #dee2e6;
                    }
                    .table-bordered th,
                    .table-bordered td {
                        border: 1px solid #dee2e6;
                    }
                    .bg-success { background-color: #d4edda !important; color: #155724; }
                    .bg-warning { background-color: #fff3cd !important; color: #856404; }
                    .bg-danger { background-color: #f8d7da !important; color: #721c24; }
                    .p-3 { padding: 1rem !important; }
                    .rounded { border-radius: 0.375rem !important; }
                    .fw-bold { font-weight: 700 !important; }
                    .text-end { text-align: right !important; }
                </style>
                
                <body>
                <div class="container">
                    <!-- Logo -->
                    <div class="text-center mb-4">
                        <img src="https://gggabbypp.com/wp-content/uploads/2025/10/logo_gggabby_projects_partners_llc-e1760637736764.png" 
                             alt="Logo" style="max-height:80px;">
                        <p style="margin-top: 10px; color: #666;">www.gggabbypp.com</p>
                    </div>
            
                    <h2 class="text-center mb-4">Quick Offer Analysis Calculator - Fix & Flip</h2>
            
                    <!-- Información del inmueble -->
                    <div class="card">
                        <div class="card-header">Property Data</div>
                        <div class="card-body">
                            <table class="table table-bordered" style="width: 100%;">
                                <tr>
                                    <td style="width: 30%;"><strong>Address:</strong></td>
                                    <td>' . esc_html($data["direccion"] ?? 'Not provided') . '</td>
                                </tr>
                                <tr>
                                    <td><strong>City:</strong></td>
                                    <td>' . esc_html($data["ciudad"] ?? 'Not provided') . '</td>
                                </tr>
                                <tr>
                                    <td><strong>Condition:</strong></td>
                                    <td>' . esc_html($data["estado_inmueble"] ?? 'Not specified') . '</td>
                                </tr>
                                <tr>
                                    <td><strong>ZIP Code:</strong></td>
                                    <td>' . esc_html($data["zip"] ?? 'Not provided') . '</td>
                                </tr>
                            </table>
                        </div>
                    </div>
                    
                    <!-- Datos de entrada -->
                    <div class="card">
                        <div class="card-header">Calculation Input</div>
                        <div class="card-body">
                            <table class="table table-bordered">
                                <tr>
                                    <td style="width: 70%;"><strong>Initial Purchase Price:</strong></td>
                                    <td class="text-end">$' . number_format((float)($data["precioInicial"] ?? 0), 2) . '</td>
                                </tr>
                                <tr>
                                    <td><strong>After Repair Value (ARV):</strong></td>
                                    <td class="text-end">$' . number_format((float)($data["arv"] ?? 0), 2) . '</td>
                                </tr>
                                <tr>
                                    <td><strong>Discount Percentage:</strong></td>
                                    <td class="text-end">' . number_format((float)($data["porcentaje"] ?? 0) * 100, 1) . '%</td>
                                </tr>
                                <tr>
                                    <td><strong>Remodeling Costs:</strong></td>
                                    <td class="text-end">$' . number_format((float)($data["costos"] ?? 0), 2) . '</td>
                                </tr>
                            </table>
                        </div>
                    </div>
            
                    <!-- Resultados -->
                    <div class="card">
                        <div class="card-header">Analysis Results</div>
                        <div class="card-body">
                            <table class="table table-bordered">
                                <tr>
                                    <td style="width: 70%;"><strong>Discount Value Applied:</strong></td>
                                    <td class="text-end">$' . number_format((float)($data["valorDescuento"] ?? 0), 2) . '</td>
                                </tr>
                                <tr>
                                    <td><strong>Maximum Recommended Offer:</strong></td>
                                    <td class="text-end">$' . number_format((float)($data["maxOferta"] ?? 0), 2) . '</td>
                                </tr>
                                <tr>
                                    <td><strong>Difference vs Initial Price:</strong></td>
                                    <td class="text-end">$' . number_format((float)($data["diferencia"] ?? 0), 2) . '</td>
                                </tr>
                                <tr>
                                    <td><strong>Total Investment Cost:</strong></td>
                                    <td class="text-end">$' . number_format((float)($data["costoTotal"] ?? 0), 2) . '</td>
                                </tr>
                                <tr>
                                    <td><strong>Estimated Gross Profit:</strong></td>
                                    <td class="text-end">$' . number_format((float)($data["ganancia"] ?? 0), 2) . '</td>
                                </tr>
                                <tr>
                                    <td><strong>Profit Margin:</strong></td>
                                    <td class="text-end">' . number_format((float)($data["porcentajeGanancia"] ?? 0), 1) . '%</td>
                                </tr>
                            </table>
                        </div>
                    </div>
            
                    <!-- Estado del proyecto -->
                    <div class="card">
                        <div class="card-body">
                            <div class="p-3 rounded fw-bold text-center ' . 
                                (isset($data["textoEstado"]) && $data["textoEstado"] === 'Viable Business' ? 'bg-success' : 
                                 (isset($data["textoEstado"]) && strpos($data["textoEstado"], 'must be reduced') !== false ? 'bg-warning' : 'bg-danger')) . '">
                                ' . esc_html($data["textoEstado"] ?? 'Status not available') . '
                            </div>
                        </div>
                    </div>
            
                    <div style="margin-top: 30px; font-size: 10px; color: #666; text-align: center;">
                        <p>Generated on ' . date('m/d/Y H:i') . ' - Fix & Flip Calculator</p>
                        <p>Created by www.gggabbypp.com</p>
                    </div>
                </div>';
                        
            error_log("✅ CFF PDF - Writing HTML to PDF...");
            $mpdf->WriteHTML($html);
            
            error_log("✅ CFF PDF - Generating PDF output...");
            $pdf_content = $mpdf->Output('', 'S');
            
            $pdf_size = strlen($pdf_content);
            error_log("✅ CFF PDF - PDF generated successfully, size: " . $pdf_size . " bytes");
            
            return $pdf_content;
            
        } catch (Exception $e) {
            error_log("❌ CFF PDF - Exception: " . $e->getMessage());
            error_log("❌ CFF PDF - Trace: " . $e->getTraceAsString());
            return false;
        }
    }
}

// ===============================
// ENVIAR CORREO - NUEVA FUNCIÓN
// ===============================

add_action('wp_ajax_cff_enviar_correo', 'cff_enviar_correo');
add_action('wp_ajax_nopriv_cff_enviar_correo', 'cff_enviar_correo');

function cff_enviar_correo() {
    // Habilitar logging detallado
    error_log("🎯📧 CFF Email - Starting email process at " . date('Y-m-d H:i:s'));
    
    try {
        // Debug: Log all received data (pero sanitizado)
        error_log("🎯📧 CFF Email - POST keys received: " . implode(', ', array_keys($_POST)));
        
        // Verificar nonce primero
        if (!isset($_POST['nonce'])) {
            error_log("❌ CFF Email - No nonce provided");
            wp_send_json_error(['msg' => 'Security token missing. Please refresh the page.']);
            return;
        }
        
        $nonce = sanitize_text_field($_POST['nonce']);
        error_log("🎯 CFF Email - Nonce received (first 10 chars): " . substr($nonce, 0, 10) . "...");
        
        if (!wp_verify_nonce($nonce, 'cff_nonce')) {
            error_log("❌ CFF Email - Nonce verification failed. Expected: cff_nonce");
            error_log("❌ CFF Email - Nonce value: " . $nonce);
            wp_send_json_error(['msg' => 'Security error. Please refresh the page and try again.']);
            return;
        }
        
        error_log("✅ CFF Email - Nonce verified successfully");

        // Verificar que estamos en AJAX
        if (!defined('DOING_AJAX') || !DOING_AJAX) {
            error_log("❌ CFF Email - Not an AJAX request");
            wp_send_json_error(['msg' => 'Invalid request type']);
            return;
        }

        // Verificar email
        if (empty($_POST['correo'])) {
            error_log("❌ CFF Email - No email provided in POST");
            wp_send_json_error(['msg' => 'Email address is required']);
            return;
        }

        $correo = sanitize_email($_POST['correo']);
        error_log("🎯 CFF Email - Email to send: " . $correo);
        
        if (!$correo || !is_email($correo)) {
            error_log("❌ CFF Email - Invalid email format: " . $_POST['correo']);
            wp_send_json_error(['msg' => 'Please enter a valid email address']);
            return;
        }
        
        error_log("✅ CFF Email - Email validated: " . $correo);

        // Generar PDF
        error_log("📄 CFF Email - Attempting to generate PDF...");
        
        // Verificar si la función de generación de PDF existe
        if (!function_exists('cff_generar_pdf_content_simple')) {
            error_log("❌ CFF Email - Function cff_generar_pdf_content_simple() not found");
            wp_send_json_error(['msg' => 'PDF generation service unavailable']);
            return;
        }
        
        error_log("✅ CFF Email - PDF function exists, calling it...");
        
        // Llamar a la función de generación de PDF
        $pdf_content = cff_generar_pdf_content_simple($_POST);
        
        if (!$pdf_content) {
            error_log("❌ CFF Email - PDF generation returned false/empty");
            
            // Verificar si mPDF está instalado
            $mpdfPath = defined('CFF_PATH') ? CFF_PATH . 'vendor/autoload.php' : '';
            if ($mpdfPath && !file_exists($mpdfPath)) {
                error_log("❌ CFF Email - mPDF not found at: " . $mpdfPath);
                wp_send_json_error(['msg' => 'PDF library not installed. Please contact administrator.']);
            } else {
                error_log("❌ CFF Email - PDF generation failed for unknown reason");
                wp_send_json_error(['msg' => 'Could not generate PDF. Please try again.']);
            }
            return;
        }
        
        $pdf_size = strlen($pdf_content);
        error_log("✅ CFF Email - PDF generated successfully, size: " . $pdf_size . " bytes");

        // Verificar si la función de envío de email existe
        if (!function_exists('cff_enviar_email_con_enlace_descarga')) {
            error_log("❌ CFF Email - Function cff_enviar_email_con_enlace_descarga() not found");
            
            // Intentar crear la función si no existe
            if (!function_exists('cff_enviar_email_con_enlace_descarga')) {
                error_log("⚠️ CFF Email - Creating fallback email function...");
                
                // Función de respaldo simple
                function cff_enviar_email_con_enlace_descarga($data, $correo, $pdf_content) {
                    error_log("📧 CFF Email - Using fallback email function");
                    
                    $subject = 'Fix & Flip Analysis Results';
                    $message = '
                    <html>
                    <body>
                        <h2>Fix & Flip Analysis Results</h2>
                        <p>Dear User,</p>
                        <p>Your Fix & Flip analysis has been completed.</p>
                        <p>Unfortunately, the PDF attachment could not be included at this time.</p>
                        <p>Please contact support for assistance.</p>
                        <p>Thank you,<br>GGGabby Projects Partners LLC</p>
                    </body>
                    </html>';
                    
                    $headers = array(
                        'Content-Type: text/html; charset=UTF-8',
                        'From: GGGabby Projects Partners LLC <info@gggabbypp.com>'
                    );
                    
                    return wp_mail($correo, $subject, $message, $headers);
                }
            }
        }

        // Enviar email
        error_log("📧 CFF Email - Attempting to send email...");
        $enviado = cff_enviar_email_con_enlace_descarga($_POST, $correo, $pdf_content);

        if ($enviado) {
            error_log("✅ CFF Email - Email sent successfully to: " . $correo);
            wp_send_json_success(['msg' => 'Email sent successfully! Please check your inbox.']);
        } else {
            error_log("❌ CFF Email - wp_mail() returned false");
            
            // Verificar errores de email
            global $phpmailer;
            if (isset($phpmailer) && is_wp_error($phpmailer->ErrorInfo)) {
                error_log("❌ CFF Email - PHPMailer error: " . $phpmailer->ErrorInfo);
            }
            
            throw new Exception('Email could not be sent. Please try again or contact support.');
        }

    } catch (Exception $e) {
        error_log("💥 CFF Email - EXCEPTION CAUGHT: " . $e->getMessage());
        error_log("💥 CFF Email - Exception trace: " . $e->getTraceAsString());
        
        // Error más específico para el usuario
        $user_message = 'An error occurred: ' . $e->getMessage();
        if (strpos($e->getMessage(), 'PDF') !== false) {
            $user_message = 'PDF generation failed. Please try again or contact support.';
        } elseif (strpos($e->getMessage(), 'email') !== false) {
            $user_message = 'Email sending failed. Please check your email address and try again.';
        }
        
        wp_send_json_error(['msg' => $user_message]);
    } finally {
        error_log("🏁 CFF Email - Process completed at " . date('Y-m-d H:i:s'));
    }
}




// ===============================
// FUNCIÓN PARA ENVIAR EMAIL CON PDF - NUEVA O CORREGIDA
// ===============================
function cff_enviar_email_con_enlace_descarga($data, $correo, $pdf_content) {
    error_log("📧 CFF Email - Saving PDF to uploads directory...");
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
    
    $upload_dir = wp_upload_dir();
    $pdf_filename = 'fix-flip-' . time() . '.pdf';
    $pdf_path = $upload_dir['path'] . '/' . $pdf_filename;
    $pdf_url  = $upload_dir['url'] . '/' . $pdf_filename;

    // Guardar PDF en el servidor
    if (!file_put_contents($pdf_path, $pdf_content)) {
        error_log("❌ CFF Email - Failed to save PDF to: " . $pdf_path);
        return false;
    }
    
    error_log("✅ CFF Email - PDF saved at: " . $pdf_path);

    $subject = 'Fix & Flip Results - ' . date('m/d/Y');

    // HTML del email
    $message = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <style>
            body {
                font-family: Arial, sans-serif;
                color: #333;
                line-height: 1.6;
            }
            .container {
                max-width: 600px;
                margin: 0 auto;
                padding: 20px;
            }
            .header {
                text-align: center;
                margin-bottom: 30px;
            }
            .card {
                background: #ffffff;
                border: 1px solid #ddd;
                border-radius: 8px;
                padding: 20px;
                margin-bottom: 20px;
            }
            .card-header {
                font-size: 18px;
                font-weight: bold;
                margin-bottom: 15px;
                color: #2c3e50;
                border-bottom: 2px solid #eee;
                padding-bottom: 10px;
            }
            .result-item {
                margin-bottom: 10px;
            }
            .label {
                font-weight: bold;
                color: #555;
            }
            .value {
                color: #2c3e50;
            }
            .status-box {
                padding: 15px;
                border-radius: 8px;
                text-align: center;
                font-weight: bold;
                margin: 20px 0;
            }
            .status-success {
                background: #d4edda;
                color: #155724;
                border: 1px solid #c3e6cb;
            }
            .status-warning {
                background: #fff3cd;
                color: #856404;
                border: 1px solid #ffeaa7;
            }
            .status-danger {
                background: #f8d7da;
                color: #721c24;
                border: 1px solid #f5c6cb;
            }
            .btn {
                display: inline-block;
                background: #0073e6;
                color: #fff !important;
                padding: 12px 24px;
                text-decoration: none;
                border-radius: 6px;
                font-weight: bold;
                margin: 20px 0;
            }
            .footer {
                text-align: center;
                margin-top: 30px;
                font-size: 12px;
                color: #777;
            }
        </style>
    </head>
    <body>
        <div class="container">
            <div class="header">
                <h2>Fix & Flip Analysis Results</h2>
                <p>Generated on ' . date('m/d/Y H:i') . '</p>
            </div>
            
            <div class="card">
                <div class="card-header">Property Information</div>
                <div class="result-item">
                    <span class="label">Address:</span>
                    <span class="value">' . esc_html($data["direccion"] ?? 'Not provided') . '</span>
                </div>
                <div class="result-item">
                    <span class="label">City:</span>
                    <span class="value">' . esc_html($data["ciudad"] ?? 'Not provided') . '</span>
                </div>
                <div class="result-item">
                    <span class="label">Property Condition:</span>
                    <span class="value">' . esc_html($data["estado_inmueble"] ?? 'Not specified') . '</span>
                </div>
                <div class="result-item">
                    <span class="label">ZIP Code:</span>
                    <span class="value">' . esc_html($data["zip"] ?? 'Not provided') . '</span>
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">Analysis Results</div>
                <div class="result-item">
                    <span class="label">Initial Price:</span>
                    <span class="value">$' . number_format((float)($data["precioInicial"] ?? 0), 2) . '</span>
                </div>
                <div class="result-item">
                    <span class="label">After Repair Value (ARV):</span>
                    <span class="value">$' . number_format((float)($data["arv"] ?? 0), 2) . '</span>
                </div>
                <div class="result-item">
                    <span class="label">Maximum Recommended Offer:</span>
                    <span class="value">$' . number_format((float)($data["maxOferta"] ?? 0), 2) . '</span>
                </div>
                <div class="result-item">
                    <span class="label">Remodeling Costs:</span>
                    <span class="value">$' . number_format((float)($data["costos"] ?? 0), 2) . '</span>
                </div>
                <div class="result-item">
                    <span class="label">Total Investment:</span>
                    <span class="value">$' . number_format((float)($data["costoTotal"] ?? 0), 2) . '</span>
                </div>
                <div class="result-item">
                    <span class="label">Estimated Gross Profit:</span>
                    <span class="value">$' . number_format((float)($data["ganancia"] ?? 0), 2) . '</span>
                </div>
                <div class="result-item">
                    <span class="label">Profit Margin:</span>
                    <span class="value">' . number_format((float)($data["porcentajeGanancia"] ?? 0), 1) . '%</span>
                </div>
            </div>';
            
            // Añadir estado
            $estado = $data["textoEstado"] ?? "Status not available";
            $status_class = "status-danger"; // Por defecto
            
            if ($estado === "Viable Business") {
                $status_class = "status-success";
            } elseif (strpos($estado, 'must be reduced') !== false) {
                $status_class = "status-warning";
            }
            
            $message .= '
            <div class="status-box ' . $status_class . '">
                ' . esc_html($estado) . '
            </div>
            
            <div style="text-align: center;">
                <a href="' . esc_url($pdf_url) . '" class="btn" target="_blank">
                    Download Full Report (PDF)
                </a>
            </div>
            
            <div class="footer">
                <p>This report was generated by the Fix & Flip Calculator</p>
                <p>Powered by <a href="https://gggabbypp.com">GGGabby Projects Partners LLC</a></p>
                <p>If you have any questions, please contact us at info@gggabbypp.com</p>
            </div>
        </div>
    </body>
    </html>';

    // Headers para email HTML
    $headers = array(
        'Content-Type: text/html; charset=UTF-8',
        'From: GGGabby Projects Partners LLC <info@gggabbypp.com>',
        'Reply-To: info@gggabbypp.com'
    );

    // Enviar email
    $result = wp_mail($correo, $subject, $message, $headers);
    
    error_log("📧 CFF Email - wp_mail result: " . ($result ? "Success" : "Failed"));
    
    return $result;
}

// ===============================
// DESCARGA DIRECTA DE PDF (Ya la tienes)
// ===============================
add_action('wp_ajax_cff_descargar_pdf', 'cff_descargar_pdf');
add_action('wp_ajax_nopriv_cff_descargar_pdf', 'cff_descargar_pdf');

function cff_descargar_pdf() {
    // Verificar nonce
    if (!wp_verify_nonce($_POST['nonce'], 'cff_nonce')) {
        http_response_code(403);
        exit('Error de seguridad: Nonce inválido');
    }

    // Limpiar buffers
    while (ob_get_level()) {
        ob_end_clean();
    }

    $data = $_POST;

    // Crear directorio temporal
    $tempDir = sys_get_temp_dir() . '/mpdf_' . md5(__FILE__);
    if (!is_dir($tempDir)) {
        if (!mkdir($tempDir, 0755, true)) {
            http_response_code(500);
            exit('No se pudo crear directorio temporal');
        }
    }

    // Verificar mPDF
    $mpdfPath = CFF_PATH . 'vendor/autoload.php';
    if (!file_exists($mpdfPath)) {
        http_response_code(500);
        exit('Error: mPDF no está instalado. Ejecuta: composer require mpdf/mpdf');
    }

    require_once $mpdfPath;

    try {
        $mpdf = new \Mpdf\Mpdf([
            'tempDir' => $tempDir,
            'mode' => 'utf-8',
            'format' => 'A4',
            'margin_left' => 15,
            'margin_right' => 15,
            'margin_top' => 15,
            'margin_bottom' => 15,
            'margin_header' => 10,
            'margin_footer' => 10
        ]);

        // Usar la función existente para generar HTML
        $html = cff_generar_html_pdf($data);
        
        $mpdf->WriteHTML($html);
        
        // Descargar PDF
        $mpdf->Output('fix-flip-resultados-' . date('Y-m-d') . '.pdf', 'D');
        exit;
        
    } catch (Exception $e) {
        while (ob_get_level()) {
            ob_end_clean();
        }
        http_response_code(500);
        exit('Error generando PDF: ' . $e->getMessage());
    }
}

// ===============================
// FUNCIÓN AUXILIAR PARA GENERAR HTML DEL PDF
// ===============================
function cff_generar_html_pdf($data) {
    // Copia el HTML de tu función cff_generar_pdf_content_simple
    // O mejor, refactoriza para reutilizar el mismo HTML
    return '
    <style>
        body { 
            font-family: DejaVu Sans, sans-serif; 
            color: #212529;
            line-height: 1.5;
            font-size: 12px;
        }
        .container {
            width: 100%;
            padding-right: 15px;
            padding-left: 15px;
            margin-right: auto;
            margin-left: auto;
        }
        .text-center {
            text-align: center !important;
        }
        .mb-4 {
            margin-bottom: 1.5rem !important;
        }
        .card {
            position: relative;
            display: flex;
            flex-direction: column;
            min-width: 0;
            word-wrap: break-word;
            background-color: #fff;
            background-clip: border-box;
            border: 1px solid rgba(0, 0, 0, 0.125);
            border-radius: 0.375rem;
            margin-bottom: 20px;
        }
        .card-header {
            padding: 0.75rem 1rem;
            margin-bottom: 0;
            background-color: rgba(0, 0, 0, 0.03);
            border-bottom: 1px solid rgba(0, 0, 0, 0.125);
            font-weight: 600;
            font-size: 1.1em;
        }
        .card-body {
            flex: 1 1 auto;
            padding: 1.25rem;
        }
        .table {
            width: 100%;
            margin-bottom: 1rem;
            color: #212529;
            border-collapse: collapse;
        }
        .table th,
        .table td {
            padding: 0.75rem;
            vertical-align: top;
            border-top: 1px solid #dee2e6;
        }
        .table-bordered th,
        .table-bordered td {
            border: 1px solid #dee2e6;
        }
        .bg-success { background-color: #d4edda !important; color: #155724; }
        .bg-warning { background-color: #fff3cd !important; color: #856404; }
        .bg-danger { background-color: #f8d7da !important; color: #721c24; }
        .p-3 { padding: 1rem !important; }
        .rounded { border-radius: 0.375rem !important; }
        .fw-bold { font-weight: 700 !important; }
        .text-end { text-align: right !important; }
    </style>
    
    <div class="container">
        <!-- Logo -->
        <div class="text-center mb-4">
            <img src="https://gggabbypp.com/wp-content/uploads/2025/10/logo_gggabby_projects_partners_llc-e1760637736764.png" 
                 alt="Logo" style="max-height:80px;">
            <p style="margin-top: 10px; color: #666;">www.gggabbypp.com</p>
        </div>

        <h2 class="text-center mb-4">Quick Offer Analysis Calculator - Fix & Flip</h2>

        <!-- Información del inmueble -->
        <div class="card">
            <div class="card-header">Property Data</div>
            <div class="card-body">
                <table class="table table-bordered" style="width: 100%;">
                    <tr>
                        <td style="width: 30%;"><strong>Address:</strong></td>
                        <td>' . esc_html($data["direccion"] ?? 'Not provided') . '</td>
                    </tr>
                    <tr>
                        <td><strong>City:</strong></td>
                        <td>' . esc_html($data["ciudad"] ?? 'Not provided') . '</td>
                    </tr>
                    <tr>
                        <td><strong>Condition:</strong></td>
                        <td>' . esc_html($data["estado_inmueble"] ?? 'Not specified') . '</td>
                    </tr>
                    <tr>
                        <td><strong>ZIP Code:</strong></td>
                        <td>' . esc_html($data["zip"] ?? 'Not provided') . '</td>
                    </tr>
                </table>
            </div>
        </div>
        
        <!-- Datos de entrada -->
        <div class="card">
            <div class="card-header">Calculation Input</div>
            <div class="card-body">
                <table class="table table-bordered">
                    <tr>
                        <td style="width: 70%;"><strong>Initial Purchase Price:</strong></td>
                        <td class="text-end">$' . number_format((float)($data["precioInicial"] ?? 0), 2) . '</td>
                    </tr>
                    <tr>
                        <td><strong>After Repair Value (ARV):</strong></td>
                        <td class="text-end">$' . number_format((float)($data["arv"] ?? 0), 2) . '</td>
                    </tr>
                    <tr>
                        <td><strong>Discount Percentage:</strong></td>
                        <td class="text-end">' . number_format((float)($data["porcentaje"] ?? 0) * 100, 1) . '%</td>
                    </tr>
                    <tr>
                        <td><strong>Remodeling Costs:</strong></td>
                        <td class="text-end">$' . number_format((float)($data["costos"] ?? 0), 2) . '</td>
                    </tr>
                </table>
            </div>
        </div>

        <!-- Resultados -->
        <div class="card">
            <div class="card-header">Analysis Results</div>
            <div class="card-body">
                <table class="table table-bordered">
                    <tr>
                        <td style="width: 70%;"><strong>Discount Value Applied:</strong></td>
                        <td class="text-end">$' . number_format((float)($data["valorDescuento"] ?? 0), 2) . '</td>
                    </tr>
                    <tr>
                        <td><strong>Maximum Recommended Offer:</strong></td>
                        <td class="text-end">$' . number_format((float)($data["maxOferta"] ?? 0), 2) . '</td>
                    </tr>
                    <tr>
                        <td><strong>Difference vs Initial Price:</strong></td>
                        <td class="text-end">$' . number_format((float)($data["diferencia"] ?? 0), 2) . '</td>
                    </tr>
                    <tr>
                        <td><strong>Total Investment Cost:</strong></td>
                        <td class="text-end">$' . number_format((float)($data["costoTotal"] ?? 0), 2) . '</td>
                    </tr>
                    <tr>
                        <td><strong>Estimated Gross Profit:</strong></td>
                        <td class="text-end">$' . number_format((float)($data["ganancia"] ?? 0), 2) . '</td>
                    </tr>
                    <tr>
                        <td><strong>Profit Margin:</strong></td>
                        <td class="text-end">' . number_format((float)($data["porcentajeGanancia"] ?? 0), 1) . '%</td>
                    </tr>
                </table>
            </div>
        </div>

        <!-- Estado del proyecto -->
        <div class="card">
            <div class="card-body">
                <div class="p-3 rounded fw-bold text-center ' . 
                    (isset($data["textoEstado"]) && $data["textoEstado"] === 'Viable Business' ? 'bg-success' : 
                     (isset($data["textoEstado"]) && strpos($data["textoEstado"], 'must be reduced') !== false ? 'bg-warning' : 'bg-danger')) . '">
                    ' . esc_html($data["textoEstado"] ?? 'Status not available') . '
                </div>
            </div>
        </div>

        <div style="margin-top: 30px; font-size: 10px; color: #666; text-align: center;">
            <p>Generated on ' . date('m/d/Y H:i') . ' - Fix & Flip Calculator</p>
            <p>Created by www.gggabbypp.com</p>
        </div>
    </div>';
}
?>