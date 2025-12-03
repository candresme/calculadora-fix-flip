<?php
/**
 * Plugin Name: Calculadora Fix & Flip
 * Description: Calculadora de análisis rápido Fix & Flip + guardado BD + envío PDF por correo
 * Version: 1.1
 * Author: Tu Nombre
 */

if (!defined('ABSPATH')) exit;

define('CFF_PATH', plugin_dir_path(__FILE__));
define('CFF_URL', plugin_dir_url(__FILE__));

if (file_exists(CFF_PATH . 'includes/admin-page.php')) {
    include_once CFF_PATH . 'includes/admin-page.php';
}

// 1. Crear tabla al activar el plugin
register_activation_hook(__FILE__, 'cff_crear_tabla');
function cff_crear_tabla() {
    global $wpdb;
    $table = $wpdb->prefix . 'calculadora_fix_flip';
    $charset = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE $table (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        direccion varchar(255),
        ciudad varchar(100),
        estado_inmueble varchar(50),
        zip varchar(10),
        correo varchar(100),
        telefono varchar(20),
        precioInicial float DEFAULT 0,
        precioFinal float DEFAULT 0,
        porcentajeDescuento float DEFAULT 0.7,
        costosRemodelacion float DEFAULT 0,
        valorDescuento float DEFAULT 0,
        valorMaxOferta float DEFAULT 0,
        diferencia float DEFAULT 0,
        posibleARV float DEFAULT 0,
        costoTotal float DEFAULT 0,
        ganancia float DEFAULT 0,
        porcentaje float DEFAULT 0,
        estado_resultado varchar(100),
        PRIMARY KEY (id)
    ) $charset;";

    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
}

// 2. Encolar scripts y estilos
add_action('wp_enqueue_scripts', 'cff_enqueue');
function cff_enqueue() {
    wp_enqueue_style('bootstrap', 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css');
    wp_enqueue_style('cff-style', CFF_URL . 'assets/style.css', [], '1.1');

    wp_enqueue_script('bootstrap-bundle', 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js', ['jquery'], null, true);
    wp_enqueue_script('cff-script', CFF_URL . 'assets/script.js', ['jquery'], '1.1', true);

    wp_localize_script('cff-script', 'cff_ajax', [
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce'    => wp_create_nonce('cff_nonce')
    ]);
}

// 3. Includes
require_once CFF_PATH . 'includes/form-handler.php';

// 4. Shortcode
add_shortcode('calculadora_fix_flip', 'cff_shortcode');
function cff_shortcode() {
    ob_start(); ?>
    <div class="container my-5" id="calculadora-fix-flip">
        <!-- Logo (cambia la URL por la tuya) -->
        <div class="text-center mb-4">
            <img src="https://gggabbypp.com/wp-content/uploads/2025/10/logo_gggabby_projects_partners_llc-e1760637736764.png" alt="Logo" style="max-height:80px;">
        </div>

        <h2 class="text-center mb-4">Quick Offer Analysis Calculator - Fix & Flip</h2>

        <form id="cff-form" class="row g-3">
            <!-- Información del inmueble -->
            <div class="col-12">
                <div class="card shadow-sm">
                    <div class="card-header">Property data</div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-12">
                                <label for="direccion">Property address:</label>
                                <input type="text" class="form-control" id="direccion" name="direccionPropiedad" required>
                            </div>
                            <div class="col-md-4">
                                <label for="ciudad">City:</label>
                                <input type="text" class="form-control" id="ciudad" name="ciudad" required></div>
                            <div class="col-md-4">
                                <label for="state">State:</label>
                                <input type="text" class="form-control" id="estado_inmueble" name="estado"  required></div>
                            <div class="col-md-4">
                                <label for="zip">Zip Code:</label>
                                <input type="text" class="form-control" id="zip" name="zip" required></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Cálculos -->
            <div class="col-12">
                <div class="card shadow-sm">
                    <div class="card-header">Data for Calculation</div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="precioInicial">Initial price to negotiate ($):</label>
                                <input type="text" class="form-control" name="precioInicial" required></div>
                            <div class="col-md-6">
                                <label for="precioFinal">Possible ARV ($):</label>
                                <input type="text" class="form-control" name="precioFinal" required></div>
                            <div class="col-md-6">
                                <label for="porcentajeDescuento">Discount percentage:</label>
                                <select class="form-select" name="porcentajeDescuento">
                                    <option value="0.70" selected>70%</option>
                                    <option value="0.65">65%</option>
                                    <option value="0.60">60%</option>
                                </select>
                            </div>
                            
                            <div class="col-md-6">
                                <label for="costosRemodelacion">Remodeling costs ($)</label>
                                <input type="text" class="form-control" name="costosRemodelacion" required></div>
                        </div>
                    </div>
                </div>
            </div>
           
            <script>
                // Formatea texto a moneda USD visualmente
                function formatCurrencyInput(input) {
                    let raw = input.value.replace(/[^0-9]/g, ""); // Solo números
                
                    // Si el campo queda vacío
                    if (raw === "") {
                        input.value = "";
                        return;
                    }
                
                    // Convierte a formato monetario
                    let number = (parseFloat(raw) / 100).toFixed(2);
                    input.value = Number(number).toLocaleString("en-US", {
                        style: "currency",
                        currency: "USD"
                    });
                }
                
                // Restaura el valor limpio al enviar
                function prepareCleanValue(input) {
                    let raw = input.value.replace(/[^0-9]/g, ""); 
                    input.value = raw === "" ? "" : parseFloat(raw) / 100;
                }
                
                document.addEventListener("DOMContentLoaded", function () {
                
                    // SOLO estos inputs
                    const moneyFields = document.querySelectorAll(
                        "input[name='precioInicial'], input[name='precioFinal'], input[name='costosRemodelacion']"
                    );
                
                    // Cuando el usuario escribe
                    moneyFields.forEach(field => {
                        field.addEventListener("input", () => formatCurrencyInput(field));
                    });
                
                    // Antes de enviar el formulario → limpia los valores
                    document.querySelector("form").addEventListener("submit", function () {
                        moneyFields.forEach(field => prepareCleanValue(field));
                    });
                });
            </script>


            <div class="col-12 text-center">
                <button type="submit" class="btn btn-success btn-lg px-5">CALCULATE</button>
            </div>
        </form>

        <!-- RESULTADOS -->
        <div id="cff-resultado" class="mt-5" style="display:none;">
            <!-- Aquí se inyectan los resultados con JS -->
            <?php echo file_get_contents(CFF_PATH . 'templates/resultado.php'); ?>
        </div>

        <!-- Contacto y envío -->
        <div class="mt-4 card shadow-sm" id="cff-contacto" style="display:none;">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="correoUsuario">Email</label>
                        <input type="email" id="correoUsuario" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label for="telefonoUsuario">Phone number</label>
                        <input type="phone" id="telefonoUsuario" class="form-control" required></div>
                    </div>
                </div>
                
                <div class="text-center mt-3">
                    <button id="cff-btn-enviar-correo" class="btn btn-primary btn-lg">Send Results (PDF)</button>
                    
                    <button id="cff-descargar-pdf" class="btn btn-secondary btn-lg">PDF Download
                </button>
                </div>

            </div>
        </div>

    </div>
    <?php
    return ob_get_clean();
}