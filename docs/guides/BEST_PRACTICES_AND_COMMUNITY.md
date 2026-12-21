# 📖 Mejores Prácticas, Contribución, Soporte y Equipo

> Documento complementario al [README principal](../../README.md). Reúne las convenciones de código, checklist de Pull Requests, Conventional Commits, licencia/planes comerciales, canales de soporte, plantillas de reporte, agradecimientos y equipo del proyecto.

---

## 📋 Tabla de Contenidos

* [Mejores Prácticas](#-mejores-prácticas)
* [Contribuir al Proyecto](#-contribuir-al-proyecto)
* [Licencia y Planes Comerciales](#-licencia-y-planes-comerciales)
* [Soporte y Contacto](#-soporte-y-contacto)
* [Agradecimientos y Equipo](#-agradecimientos-y-equipo)

---

## 📖 Mejores Prácticas

> ⚠️ Antes de escribir código, revisa las **4 reglas obligatorias** en [AGENTS.md](../../AGENTS.md): Multi-Tenancy (`BelongsToTenant`), Service Layer (controladores delgados), OpenAPI PHP 8 activo y Zero Placeholders.

### Desarrollo

#### Convenciones de Código

```php
// 1. Nombres descriptivos en español
public function obtenerProductosPorCategoria(int $categoriaId): Collection { }
// EVITAR: function getProds($id) { }

// 2. Métodos cortos y delgados (delegando lógica al Service)
public function store(CreateProductRequest $request): ProductoResource
{
    $producto = $this->productoService->crear($request->validated());

    return new ProductoResource($producto);
}

// 3. Usar early returns
public function ejecutar(Usuario $usuario): JsonResponse
{
    if (! $this->puedeEjecutar($usuario)) {
        return response()->json(['message' => 'No autorizado'], 403);
    }

    return response()->json($this->procesar());
}

// 4. Validación siempre en FormRequest dedicado
public function rules(): array
{
    return [
        'nombre' => ['required', 'string', 'max:100'],
        'email' => ['required', 'email', 'unique:usuarios'],
        'edad' => ['integer', 'between:18,100'],
    ];
}
```

#### `strict_types`, Type Hints y Return Types

Todo archivo PHP en `app/` lleva `declare(strict_types=1);` y tipado estricto (validado por PHPStan Nivel 8 Puro):

```php
// ✅ Siempre usar type hints y return types
public function buscar(string $termino): Collection
{
    return $this->usuarios
        ->where('nombre', 'like', "%{$termino}%")
        ->get();
}

// ✗ Evitar tipos genéricos o ausentes
public function buscar($termino) { }
```

#### Composición sobre Herencia

```php
// ✅ Usar traits reutilizables
class Producto extends Model
{
    use BelongsToTenant;
    use HasCustomSoftDeletes;
}
```

### Testing

#### Nomenclatura y Patrón Arrange-Act-Assert

```php
// ✅ Nombres claros y específicos con atributo #[Test]
#[Test]
public function crear_producto_valido(): void
{
    // Arrange
    $datos = [
        'nombre' => 'Producto Test',
        'precio' => 100.00,
    ];

    // Act
    $response = $this->postJson('/api/productos', $datos);

    // Assert
    $response->assertCreated();
    $this->assertDatabaseHas('productos', $datos);
}
```

### Deployment

#### Pre-Deploy Checklist

* [ ] Todos los tests pasando (`make test`)
* [ ] PHPStan Nivel 8 Puro sin errores (`make phpstan`)
* [ ] Code style PSR-12 válido (`docker compose exec -T php ./vendor/bin/pint --test`)
* [ ] Migraciones verificadas (`php artisan migrate:status`)
* [ ] Caché de rutas OK (`php artisan route:cache && php artisan route:clear`)
* [ ] Documentación OpenAPI y contratos TS actualizados (`l5-swagger:generate` + `pnpm run contracts:generate`)
* [ ] Versión SemVer consistente (`make version-check`) y `CHANGELOG.md` actualizado

#### Rollback Rápido

```bash
# Si algo falla en producción
make rollback

# O manual
git revert HEAD
php artisan migrate:rollback
redis-cli FLUSHDB
```

---

## 🤝 Contribuir al Proyecto

> 📘 Ver también la guía extendida para colaboradores en [CONTRIBUTING.md](CONTRIBUTING.md).

¡Apreciamos todas las contribuciones! El código fuente se distribuye bajo **Apache License 2.0** y cualquiera puede contribuir (conforme a la Sección 5 de la licencia).

### Procedimiento de Contribución

1. **Fork el proyecto** en GitHub.
2. **Clona tu fork** localmente:
   ```bash
   git clone https://github.com/TU_USUARIO/Senselab_Core_API.git
   cd Senselab_Core_API
   git remote add upstream https://github.com/SenseLab-dev/Senselab_Core_API.git
   ```
3. **Crea una rama** (nunca edites directamente sobre `main`):
   ```bash
   git checkout main
   git pull upstream main

   git checkout -b feat/agregar-facturacion-pdf
   # o
   git checkout -b fix/corregir-bug-login
   # o
   git checkout -b docs/mejorar-readme
   ```
4. **Haz cambios y commit** siguiendo Conventional Commits:
   ```bash
   git add .
   git commit -m "feat: agregar soporte para facturas PDF"
   ```
5. **Sube tu rama** y **abre un Pull Request** describiendo el problema resuelto, tests y capturas si aplica.
6. **Espera revisión y feedback** del equipo.

### Guía de Estándares de Código

* **PSR-12 (Laravel Pint)**: Formateo automático con `./vendor/bin/pint`.
* **Variables y métodos**: español descriptivo (`obtenerProductosPorCategoria`).
* **Clases y namespaces**: `PascalCase` (`ProductoController`).
* **Constantes**: `UPPER_SNAKE_CASE` (`MAX_DESCRIPCION_LENGTH = 255`).
* **Booleanos**: prefijo `es` o `tiene` (`esActivo`, `tienePermiso`).
* **PHPDoc**: Documentar métodos públicos complejos, excepciones y tipos genéricos (`Collection<int, Producto>`).

### Checklist Antes de Enviar PR

* [ ] Código sigue PSR-12 (`pint --test`) y `declare(strict_types=1);`
* [ ] Cumple las 4 reglas de [AGENTS.md](../../AGENTS.md)
* [ ] Todo está documentado (PHPDoc + OpenAPI `#[OA\*]` si aplica)
* [ ] Tests nuevos/actualizados y todos pasan (`make test`)
* [ ] PHPStan Nivel 8 Puro sin errores
* [ ] Sin breaking changes no documentados
* [ ] Commits siguen Conventional Commits
* [ ] Documentación y `CHANGELOG.md` actualizados (si aplica)

### Conventional Commits

Formato:

```text
<tipo>(<scope>): <descripción corta>

<descripción larga - opcional>

Fixes #123
```

**Tipos:** `feat:`, `fix:`, `docs:`, `style:`, `refactor:`, `perf:`, `test:`, `security:`, `chore:`.

**Ejemplos:**

```bash
git commit -m "feat(permisos): agregar permiso para auditar cambios"
git commit -m "fix(cache): corregir invalidación en multi-tenant"
git commit -m "docs: mejorar guía de instalación"
git commit -m "test(facturacion): agregar 5 casos de prueba nuevos"
```

### Áreas de Contribución

| Área | Dificultad | Ayuda Necesaria |
| --- | --- | --- |
| 📚 Docs | Fácil | Siempre |
| 🐛 Bug Fixes | Fácil–Media | Issue labels: `bug` |
| ✨ Features | Media–Difícil | Issues abiertos |
| 🧪 Tests | Fácil–Media | Mutantes y edge cases |
| ⚡ Performance | Difícil | Benchmarks establecidos |

### Código de Conducta

Esperamos que todos los contribuyentes sean respetuosos y constructivos.

* **No toleramos**: lenguaje ofensivo o discriminatorio, abuso o acoso, spam o auto-promoción inapropiada.
* **Sí valoramos**: feedback constructivo, ayuda a otros contribuyentes, documentación clara y tests de calidad.

---

## 📄 Licencia y Planes Comerciales

Este proyecto se distribuye bajo **Apache License 2.0 (`Apache-2.0`)**. Se permite su uso en productos comerciales, incluidos productos cerrados, conforme a sus términos. Al redistribuir el código o trabajos derivados, conserva la licencia y los avisos requeridos e identifica los archivos modificados. Consulta [`LICENSE`](../../LICENSE). Las marcas, logos y assets de Senselab no se licencian bajo Apache 2.0, y las dependencias de terceros mantienen sus propias licencias.

### 💼 Planes Comerciales

Ofrecemos planes comerciales para empresas que requieran:

* 🚀 **Alta disponibilidad** (High Availability)
* 🧩 **Módulos adicionales** exclusivos
* 🛠️ **Soporte prioritario** y SLAs personalizados

---

## 📞 Soporte y Contacto

### Canales de Soporte

| Canal | Respuesta | Mejor Para |
| --- | --- | --- |
| **Email** | 24–48h | Consultas comerciales/serias, reportes de seguridad |
| **GitHub Issues** | 24–72h | Bugs, features, preguntas técnicas |
| **Discussions** | 1–2 días | Conversaciones, ideas, votación de features |

### Contactos

* **📧 Email (Corporativo / Técnico / Seguridad)**: [deadmooncr@gmail.com](mailto:deadmooncr@gmail.com)
* **🌐 Web**: [scisenselab.com](https://scisenselab.com)
* **🐙 GitHub Org**: [SenseLab-dev](https://github.com/orgs/SenseLab-dev)
* **📚 Repo Dev**: [Senselab Repositorio para Developers](https://sites.google.com/view/repdevsenselab/home/repositorio)
* **🐛 Issues**: [GitHub Issues](https://github.com/SenseLab-dev/Senselab_Core_API/issues)
* **💬 Discussions**: [GitHub Discussions](https://github.com/SenseLab-dev/Senselab_Core_API/discussions)

### Reportar Bugs

Abre un issue en GitHub incluyendo:

```markdown
## Descripción
[Explica brevemente]

## Pasos para Reproducir
1. Hacer esto...
2. Luego esto...

## Comportamiento Esperado / Actual
[Qué debería pasar vs qué está pasando]

## Entorno
- OS: [e.g. Ubuntu 24.04]
- PHP: [e.g. 8.4.28]
- Laravel: [e.g. 12.77.0]

## Logs
[Pega el error relevante aquí]
```

### Reportar Vulnerabilidades de Seguridad

**NUNCA publiques vulnerabilidades en GitHub Issues.** Envía un email privado a [deadmooncr@gmail.com](mailto:deadmooncr@gmail.com) con descripción clara, pasos para reproducir, impacto potencial, versión afectada y tu información de contacto.

---

## 🙏 Agradecimientos y Equipo

### Frameworks y Librerías

* [**Laravel Framework**](https://laravel.com) — Framework PHP moderno
* [**Spatie Multitenancy**](https://github.com/spatie/laravel-multitenancy) — Multi-tenancy flexible
* [**Laravel Sanctum**](https://laravel.com/docs/sanctum) — Autenticación API segura
* [**DOMPdf**](https://dompdf.github.io) — Generación de PDFs
* [**Google Gemini AI**](https://ai.google.dev) — Servicios de IA
* [**PHPUnit**](https://phpunit.de) — Framework de testing

### Comunidad y Organizaciones

* Comunidad Laravel Costa Rica, comunidad PHP en español y todos los contribuidores y usuarios.
* [**Senselab**](https://scisenselab.com) — Patrono principal del proyecto (*Empresa familiar costarricense | Build with Sense*).

### 👥 Equipo

#### Desarrollador Principal y Arquitecto

**Jeremy Arias Solano**

* Co-fundador de Senselab
* Arquitecto de software y desarrollador principal de Senselab Core API
* Especialista en Laravel, PHP y sistemas ERP
* GitHub: [@jeremy-sud](https://github.com/jeremy-sud)

#### Roles Abiertos / Colaboración

Estamos siempre abiertos a colaborar con:

* ✨ **Backend Developers** — Laravel, PHP, MySQL
* 🎨 **Frontend Developers** — Vue/React/Next.js
* 📱 **Mobile Developers** — React Native
* 📊 **DevOps Engineers** — Docker, Kubernetes
* 📖 **Technical Writers** — Documentación

¿Interesado? Escríbenos a [deadmooncr@gmail.com](mailto:deadmooncr@gmail.com).
