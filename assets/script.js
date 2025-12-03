document.addEventListener("DOMContentLoaded", () => {
    
    // Modifica la función cffGuardarEnBD para mejor debugging
    function cffGuardarEnBD() {
        if (!window.cff_datos) {
            console.warn("⚠️No calculated data to save");
            return Promise.resolve({success: false});
        }
    
        const datos = new FormData();
        datos.append("action", "cff_guardar");
        datos.append("nonce", cff_ajax.nonce);
        
        // Datos de contacto
        datos.append("direccion", document.getElementById("direccion").value);
        datos.append("ciudad", document.getElementById("ciudad").value);
        datos.append("estado_inmueble", document.getElementById("estado_inmueble").value);
        datos.append("zip", document.getElementById("zip").value);
        datos.append("correo", document.getElementById("correoUsuario").value || "");
        datos.append("telefono", document.getElementById("telefonoUsuario").value || "");
    
        // Datos calculados
        datos.append("precioInicial", window.cff_datos.precioInicial);
        datos.append("arv", window.cff_datos.arv);
        datos.append("porcentaje", window.cff_datos.porcentaje);
        datos.append("costos", window.cff_datos.costos);
        datos.append("valorDescuento", window.cff_datos.valorDescuento);
        datos.append("maxOferta", window.cff_datos.maxOferta);
        datos.append("diferencia", window.cff_datos.diferencia);
        datos.append("costoTotal", window.cff_datos.costoTotal);
        datos.append("ganancia", window.cff_datos.ganancia);
        datos.append("porcentajeGanancia", window.cff_datos.porcentajeGanancia);
        datos.append("textoEstado", window.cff_datos.textoEstado);
    
        console.log("📤 CFF_JS_DEBUG - Enviando datos a BD:", Object.fromEntries(datos.entries()));
    
        return fetch(cff_ajax.ajax_url, {
            method: "POST",
            body: datos
        })
        .then(r => {
            console.log("📨 CFF_JS_DEBUG - Status BD:", r.status);
            return r.json();
        })
        .then(res => {
            console.log("📨 CFF_JS_DEBUG - Respuesta BD completa:", res);
            return res;
        })
        .catch(error => {
            console.error("💥 CFF_JS_DEBUG - Error BD:", error);
            return {success: false, data: {msg: error.message}};
        });
    }

    const form = document.getElementById("cff-form");
    const resultado = document.getElementById("cff-resultado");
    const contacto = document.getElementById("cff-contacto");

    function normalizeNumber(val) {
        if (!val) return 0;
        return parseFloat(String(val).replace(/[^0-9.-]/g, '')) || 0;
    }

    form.addEventListener("submit", e => {
        e.preventDefault();

        const precioInicial = normalizeNumber(form.precioInicial.value);
        const arv = normalizeNumber(form.precioFinal.value);
        const costos = normalizeNumber(form.costosRemodelacion.value);
        const porcentaje = parseFloat(form.porcentajeDescuento.value);

        const valorDescuento = arv * porcentaje;
        const maxOferta = valorDescuento - costos;
        const diferencia = maxOferta - precioInicial;
        const costoTotal = precioInicial + costos;  
        const ganancia = arv - costoTotal;
        const porcentajeGanancia = arv > 0 ? (ganancia / arv) * 100 : 0;

        // Mostrar resultados
        const fmt = n => '$' + n.toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
        document.getElementById("cff_valorAplicado").innerText = fmt(valorDescuento);
        document.getElementById("cff_valorMaximo").innerText = fmt(maxOferta);
        document.getElementById("cff_diferencia").innerText = fmt(diferencia);
        document.getElementById("cff_posibleARV").innerText = fmt(arv);
        document.getElementById("cff_costoTotal").innerText = fmt(costoTotal);
        document.getElementById("cff_gananciaBruta").innerText = fmt(ganancia);
        document.getElementById("cff_porcentajeGanancia").innerText = porcentajeGanancia.toFixed(1) + '%';

        // Semáforo
        const semaforo = document.getElementById("cff_semaforo");
        let textoEstado = "";
        if (maxOferta >= precioInicial) {
            semaforo.style.background = "#d4edda";
            textoEstado = "Viable Business";
        } else if (maxOferta >= precioInicial * 0.95) {
            semaforo.style.background = "#fff3cd";
            textoEstado = "For the business to be viable, the initial purchase price must be reduced.";
        } else {
            semaforo.style.background = "#f8d7da";
            textoEstado = "Non-viable business";
        }
        semaforo.innerText = textoEstado;

        // Guardar datos en memoria
        window.cff_datos = { 
            precioInicial,
            arv,
            costos,
            porcentaje,
            maxOferta,
            diferencia,
            ganancia,
            porcentajeGanancia,
            textoEstado,
            valorDescuento,
            costoTotal
        };

        resultado.style.display = "block";
        contacto.style.display = "block";
    });

    // Enviar correo con PDF adjunto
    // ========== ENVIAR CORREO ==========
    document.getElementById("cff-btn-enviar-correo").addEventListener("click", async () => {
        try {
            // Validaciones iniciales
            const correoInput = document.getElementById("correoUsuario");
            if (!correoInput) {
                throw new Error("Email field not found");
            }
            
            const correo = correoInput.value.trim();
            if (!correo) {
                return alert("Please enter your email address");
            }
            
            if (!window.cff_datos) {
                return alert("Please calculate first before sending email");
            }
            
            // Validar formato de email
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!emailRegex.test(correo)) {
                return alert("Please enter a valid email address");
            }
    
            // Mostrar loading
            const btn = document.getElementById("cff-btn-enviar-correo");
            const originalText = btn.textContent;
            btn.textContent = "Sending...";
            btn.disabled = true;
    
            console.log("📧 CFF - Starting email sending process...");
            console.log("📧 Email:", correo);
            console.log("📊 Data available:", window.cff_datos);
            console.log("🔑 Nonce:", cff_ajax.nonce);
            console.log("🔗 AJAX URL:", cff_ajax.ajax_url);
    
            // 1. Save to database first
            console.log("💾 Step 1: Saving to database...");
            const saveResult = await cffGuardarEnBD();
            
            if (!saveResult.success) {
                console.error("❌ Database save failed:", saveResult);
                throw new Error("Failed to save data to database: " + (saveResult.error || "Unknown error"));
            }
            
            console.log("✅ Database saved successfully, ID:", saveResult.data?.id || "N/A");
    
            // 2. Prepare email data
            console.log("📝 Step 2: Preparing email data...");
            
            // Crear FormData de manera más explícita
            const emailData = new FormData();
            emailData.append("action", "cff_enviar_correo");
            emailData.append("nonce", cff_ajax.nonce);
            emailData.append("correo", correo);
            
            // Agregar contact data usando el operador ?. seguro
            const contactFields = [
                { id: "telefonoUsuario", field: "telefono" },
                { id: "direccion", field: "direccion" },
                { id: "ciudad", field: "ciudad" },
                { id: "zip", field: "zip" },
                { id: "estado_inmueble", field: "estado_inmueble" }
            ];
            
            contactFields.forEach(({ id, field }) => {
                const element = document.getElementById(id);
                emailData.append(field, element ? element.value : "");
            });
    
            // Agregar calculated data
            Object.entries(window.cff_datos).forEach(([key, value]) => {
                emailData.append(key, value);
            });
    
            // Agregar timestamp
            emailData.append("timestamp", new Date().toISOString());
            
            // DEBUG: Verificar todos los datos que se envían
            console.log("📤 Data to be sent:");
            for (let [key, value] of emailData.entries()) {
                console.log(`  ${key}: ${value}`);
            }
    
            // 3. Send email
            console.log("🚀 Step 3: Sending email request...");
            
            // Configuración de fetch con timeout
            const controller = new AbortController();
            const timeoutId = setTimeout(() => controller.abort(), 30000); // 30 seg timeout
            
            try {
                const response = await fetch(cff_ajax.ajax_url, {
                    method: "POST",
                    body: emailData,
                    signal: controller.signal
                });
                
                clearTimeout(timeoutId);
                
                console.log("📨 HTTP Status:", response.status, response.statusText);
                console.log("📨 Response headers:", Object.fromEntries(response.headers.entries()));
    
                if (!response.ok) {
                    // Intentar leer el error de diferentes maneras
                    let errorText = '';
                    try {
                        errorText = await response.text();
                        console.error("❌ Server response (text):", errorText);
                        
                        // Intentar parsear como JSON
                        try {
                            const errorJson = JSON.parse(errorText);
                            console.error("❌ Server response (parsed JSON):", errorJson);
                            throw new Error(`Server error ${response.status}: ${errorJson.data?.msg || errorJson.message || 'Unknown error'}`);
                        } catch {
                            // Si no es JSON, usar el texto
                            throw new Error(`Server error ${response.status}: ${errorText.substring(0, 200)}`);
                        }
                    } catch (parseError) {
                        throw new Error(`Server error ${response.status}: Unable to read response`);
                    }
                }
    
                const result = await response.json();
                console.log("📨 Server response:", result);
    
                if (result.success) {
                    console.log("✅ Email sent successfully!");
                    alert("Email sent successfully! Check your inbox.");
                } else {
                    console.error("❌ Server reported error:", result.data?.msg);
                    throw new Error(result.data?.msg || "Failed to send email");
                }
    
            } catch (fetchError) {
                if (fetchError.name === 'AbortError') {
                    throw new Error("Request timeout - server took too long to respond");
                }
                throw fetchError;
            }
    
        } catch (error) {
            console.error("💥 Email sending failed:", error);
            console.error("💥 Error stack:", error.stack);
            
            // User-friendly error messages
            let userMessage = error.message;
            
            if (error.message.includes("400")) {
                userMessage = "Invalid request. Please refresh the page and try again.";
            } else if (error.message.includes("403")) {
                userMessage = "Security error. Please refresh the page.";
            } else if (error.message.includes("404")) {
                userMessage = "Service not found. Please contact support.";
            } else if (error.message.includes("timeout")) {
                userMessage = "Server timeout. Please try again.";
            } else if (error.message.includes("network") || error.message.includes("Network")) {
                userMessage = "Network error. Please check your connection.";
            } else if (error.message.includes("Failed to fetch")) {
                userMessage = "Cannot connect to server. Please try again later.";
            }
            
            alert(`Error: ${userMessage}`);
            
        } finally {
            // Restore button
            const btn = document.getElementById("cff-btn-enviar-correo");
            if (btn) {
                btn.textContent = "Send Email with PDF";
                btn.disabled = false;
            }
            console.log("🔄 Process completed");
        }
    });

    // Descargar PDF
    document.getElementById("cff-descargar-pdf").addEventListener("click", async () => {

        if (!window.cff_datos) {
            console.warn("⚠️ CFF_JS_DEBUG - Intento de descarga sin datos calculados");
            return alert("First do the calculation.");
        }
    
        const datos = new FormData();
        datos.append("action", "cff_descargar_pdf");
        datos.append("nonce", cff_ajax.nonce);
    
        // Datos de contacto
        datos.append("direccion", document.getElementById("direccion").value);
        datos.append("ciudad", document.getElementById("ciudad").value);
        datos.append("estado_inmueble", document.getElementById("estado_inmueble").value);
        datos.append("zip", document.getElementById("zip").value);
    
        // Datos calculados
        Object.keys(window.cff_datos).forEach(k => {
            datos.append(k, window.cff_datos[k]);
        });
    
        console.log("📥 CFF_JS_DEBUG - Iniciando descarga de PDF...");
        console.log("📊 CFF_JS_DEBUG - Datos para PDF:", window.cff_datos);
        
        try {
            const resultadoGuardado = await cffGuardarEnBD();
            console.log("💾 Resultado guardado:", resultadoGuardado);
            
            if (!resultadoGuardado.success) {
                alert("Error when saving to database");
                return;
            }
            
        } catch (error) {
            console.error("❌ Error al guardar:", error);
            alert("Error when saving");
            return;
        }
        

        // Descargar PDF
        fetch(cff_ajax.ajax_url, {
            method: "POST",
            body: datos
        })
        .then(r => {
            console.log("📨 CFF_JS_DEBUG - Status descarga:", r.status, r.statusText);
            
            if (!r.ok) {
                // Si hay error, intentar leer el mensaje de error
                return r.text().then(text => {
                    throw new Error(`Error ${r.status}: ${text}`);
                });
            }
            return r.blob();
        })
        .then(blob => {
            console.log("✅ CFF_JS_DEBUG - PDF recibido, tamaño:", blob.size, "bytes");
            
            if (blob.size === 0) {
                throw new Error("El PDF recibido está vacío");
            }
            
            const url = URL.createObjectURL(blob);
            const a = document.createElement("a");
            a.href = url;
            a.download = "fix-flip-resultados.pdf";
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            URL.revokeObjectURL(url);
            
            console.log("✅ CFF_JS_DEBUG - PDF descargado exitosamente");
        })
        .catch(error => {
            console.error('💥 CFF_JS_DEBUG - Error descargando PDF:', error);
            alert("Error descargando PDF: " + error.message);
        });
        
        
        // Debug temporal - verificar acciones
        fetch(cff_ajax.ajax_url, {
            method: "POST",
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'action=cff_debug_actions'
        })
        .then(r => r.json())
        .then(res => {
            console.log("Acciones registradas:", res);
        });
            });
            
            
            
            
            
    // Función para probar el endpoint de email
    function testEmailEndpoint() {
        console.log("🧪 Testing email endpoint...");
        
        const testData = new FormData();
        testData.append("action", "cff_enviar_correo");
        testData.append("nonce", cff_ajax.nonce);
        testData.append("correo", "test@example.com");
        
        console.log("🧪 Sending test data...");
        
        fetch(cff_ajax.ajax_url, {
            method: "POST",
            body: testData
        })
        .then(async response => {
            console.log("🧪 Response status:", response.status);
            const text = await response.text();
            console.log("🧪 Response text:", text);
            
            try {
                const json = JSON.parse(text);
                console.log("🧪 Parsed JSON:", json);
            } catch {
                console.log("🧪 Not valid JSON");
            }
        })
        .catch(error => {
            console.error("🧪 Fetch error:", error);
        });
    }
    
    // Ejecuta esto en la consola del navegador
    testEmailEndpoint();

});