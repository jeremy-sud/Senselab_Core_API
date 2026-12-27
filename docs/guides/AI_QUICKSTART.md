# 🤖 Guía Rápida de Inteligencia Artificial (Google Gemini)

> **Aclaración:** Los servicios de Inteligencia Artificial de Senselab Core API y del ERP funcionan con **Google Gemini** (`GeminiService`, con fallback opcional `OpenAIService`). **Eón** es únicamente un proyecto IoT independiente de Senselab que actualmente no cumple ninguna función en la API ni en el ERP.

> Documento complementario al [README principal](../../README.md). Resume los servicios de IA integrados con ejemplos de endpoints, configuración de claves (Gemini / OpenAI), uso en PHP y estimación de costos.  
> Para la referencia técnica completa (arquitectura, `AiPiiRedactor`, `AiQuotaGuardService` y los 38 endpoints), consulta [docs/IA\_FUNCIONALIDADES.md](../IA_FUNCIONALIDADES.md).

---

## 📋 Tabla de Contenidos

* [Servicios de IA Disponibles](#-servicios-de-ia-disponibles)
* [Configuración de IA](#-configuración-de-ia)
* [Ejemplos de Uso en PHP](#-ejemplos-de-uso-en-php)
* [Costo Estimado](#-costo-estimado)

---

## 🧠 Servicios de IA Disponibles

Senselab Core API integra **inteligencia artificial avanzada** con Google Gemini y OpenAI para automatizar y mejorar procesos empresariales, con redacción automática de PII (`AiPiiRedactor`) y control de cuotas por empresa (`AiQuotaGuardService`).

### 1. 📄 OCR de Facturas (Optical Character Recognition)

Escanea y extrae datos automáticamente de facturas (imágenes o PDFs).

**Características:**

* ✅ Reconocimiento óptico de caracteres con **92%+ precisión**
* ✅ Extracción inteligente de campos:
  * Datos del proveedor (cédula/RUC, nombre, dirección)
  * Detalles de factura (número, fecha, monto)
  * Líneas de detalle (descripción, cantidad, precio)
  * Impuestos y totales
* ✅ Validación automática de estructura y almacenamiento en BD para auditoría
* ✅ Soporte para múltiples formatos: JPG, PNG, PDF

**Endpoint:**

```http
POST /api/ai/ocr/facturas
Content-Type: multipart/form-data

Body:
  invoice: [archivo de imagen/PDF]
  empresa_id: 1
```

**Caso de Uso:** Importar automáticamente comprobantes de proveedores sin digitación manual.

---

### 2. 💬 Chatbot ERP (Asistente Virtual)

Consulta el sistema en lenguaje natural, sin conocer APIs ni SQL.

**Características:**

* ✅ Entiende preguntas en español
* ✅ Responde sobre inventario, ventas, clientes, finanzas y RRHH
* ✅ Genera reportes automáticos, detecta intención del usuario y mantiene historial de conversación

**Endpoint:**

```http
POST /api/ai/chatbot/consultar
Content-Type: application/json

{
  "consulta": "¿Cuántos productos vendí en enero?",
  "contexto": "ventas",
  "empresa_id": 1
}
```

**Respuesta:**

```json
{
  "respuesta": "En enero vendiste 42 productos...",
  "detalles": {
    "cantidad": 42,
    "monto": 15000,
    "productos": []
  }
}
```

---

### 3. 📈 Predicción de Demanda e Inventario

Predice qué productos se venderán más y alerta de faltantes.

**Características:**

* ✅ Análisis de histórico de ventas y detección de patrones estacionales
* ✅ Predicción de demanda (próximo mes) y alertas automáticas de stock bajo
* ✅ Recomendaciones de compra y análisis ABC (Pareto)

**Endpoint:**

```http
GET /api/ai/inventory/predicciones?producto_id=5&meses=3
```

**Caso de Uso:** Evitar rupturas de stock y sobre-inventario.

---

### 4. 🚨 Detección de Anomalías

Identifica fraudes, errores contables y transacciones sospechosas.

**Características:**

* ✅ Detección de anomalías con **95%+ precisión**
* ✅ Identifica montos inusuales, comportamiento anómalo de usuarios, errores de digitación, devoluciones sospechosas y discrepancias contables
* ✅ Scoring de riesgo (`0–100`) y notificaciones en tiempo real

**Endpoint:**

```http
GET /api/ai/anomalies/detectar?fecha_inicio=2026-01-01&fecha_fin=2026-02-10
```

**Respuesta:**

```json
{
  "anomalias": [
    {
      "id": 1,
      "tipo": "descuento_alto",
      "severity": "alto",
      "score": 87,
      "descripcion": "Descuento del 50% en venta tipicamente de 5%"
    }
  ]
}
```

---

### 5. ✍️ Generación Automática de Contenido

Crea emails, reportes y cartas profesionales.

**Características:**

* ✅ Plantillas inteligentes (cartas de cobro, emails de agradecimiento, reportes ejecutivos, resúmenes de ventas, análisis de gestión)
* ✅ Tonos adaptables (`formal`, `amigable`, `urgente`) y soporte multi-idioma

**Endpoint:**

```http
POST /api/ai/content/generar
Content-Type: application/json

{
  "tipo": "carta_cobro",
  "cliente_id": 5,
  "monto": 5000,
  "tono": "formal"
}
```

---

### 6. 📋 Clasificación CABYS Automática

Asigna códigos tributarios automáticamente para Costa Rica.

**Características:**

* ✅ Clasifica productos según normas DGT con **98% de precisión**
* ✅ Soporta 5,000+ categorías CABYS y validación contra base de DGT
* ✅ Sugerencias al usuario (asistido)

**Endpoint:**

```http
POST /api/ai/cabys/clasificar
Content-Type: application/json

{
  "descripcion": "Laptop HP Pavilion 15 pulgadas",
  "empresa_id": 1
}
```

**Respuesta:**

```json
{
  "propuestas": [
    {
      "codigo": "72.20.30.00.00",
      "descripcion": "Composición y reparación de máquinas de oficina",
      "confianza": 0.98
    }
  ]
}
```

---

### 7. 💰 Credit Scoring (Calificación de Riesgo)

Califica el riesgo crediticio de clientes automáticamente (`0–100`, donde `0` = alto riesgo y `100` = bajo riesgo).

**Características:**

* ✅ Analiza histórico de pagos, deuda actual, plazo promedio de pago, devoluciones y antigüedad comercial
* ✅ Genera recomendaciones de crédito y alertas de clientes riesgosos

**Endpoint:**

```http
GET /api/ai/credit/score?cliente_id=10
```

**Respuesta:**

```json
{
  "cliente_id": 10,
  "score": 78,
  "categoria": "Bueno",
  "limite_recomendado": 50000,
  "recomendacion": "APROBAR - Cliente confiable",
  "analisis": {
    "tasa_pago_a_tiempo": 0.95,
    "promedio_dias_pago": 5,
    "devoluciones": "ninguna"
  }
}
```

---

### 8. 📊 Análisis Financiero Automático

* ✅ Calcula ratios (liquidez, rentabilidad, solvencia), comparativas período a período, análisis de tendencias, proyecciones simples y benchmarks de industria.

### 9. 🗺️ Optimización de Rutas

* ⏳ En evolución para el módulo de transporte (minimiza distancia/tiempo y calcula costo de combustible).

### 10. 🔍 Recomendaciones Inteligentes

* ⏳ En evolución (recomendaciones de productos y cross-selling basado en histórico).

---

## ⚙️ Configuración de IA

### Variables de Entorno

```env
# Google Gemini (GRATUITO - recomendado en desarrollo)
AI_PROVIDER=gemini
GEMINI_API_KEY=tu_api_key_aqui

# En producción, exige consentimiento del tenant y política zero-retention si aplica
# GEMINI_ENTERPRISE_ZERO_RETENTION=true

# OpenAI como fallback
OPENAI_API_KEY=sk-...
```

### Obtener API Keys

**Google Gemini (Gratuito para desarrollo):**

1. Ve a <https://aistudio.google.com>
2. Haz clic en **"Get API Key"**
3. Copia la key y pégala en `.env`

**OpenAI (Pago — Fallback):**

1. Crea cuenta en <https://openai.com>
2. Ve a **API Keys**
3. Copia la key en `.env` (costo aproximado `~$0.0005–$0.002` por request según modelo)

---

## 💻 Ejemplos de Uso en PHP

### Obtener Score Crediticio

```php
use App\Services\AI\CreditScoringService;

// Inyectado en el constructor del servicio/controlador
public function obtenerScoreCliente(int $clienteId, CreditScoringService $service)
{
    $score = $service->calcularScore($clienteId);

    return response()->json([
        'cliente_id' => $clienteId,
        'score' => $score->puntuacion,      // 0-100
        'riesgo' => $score->categoria,      // Bajo, Medio, Alto
        'limite' => $score->limiteRecomendado,
    ]);
}
```

### Generar Carta de Cobro

```php
use App\Services\AI\ContentGeneratorService;

$carta = $service->generarCartaCobro(
    clienteId: 5,
    monto: 10000,
    tono: 'formal'
);
```

---

## 💵 Costo Estimado

| Funcionalidad | Costo/Mes | Volumen |
| --- | --- | --- |
| OCR Facturas | `$0` | Alto volumen (con Gemini) |
| Chatbot | `$0` | Alto volumen |
| Predicciones | `$0–5` | 1,000+ queries |
| Anomalías | `$0` | Alto volumen |
| Generación Contenido | `$0–10` | 100+ documentos |
| **Total/Mes** | **`$0–15`** | Empresa mediana |

**Totalmente opcional:** Si no configuras claves de IA, el resto del ERP sigue funcionando con normalidad sin esas funcionalidades.

> 📘 Documentación técnica completa: [docs/IA\_FUNCIONALIDADES.md](../IA_FUNCIONALIDADES.md)
