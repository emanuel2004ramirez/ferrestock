# Verificación de una funcionalidad

## Comprobar antes de entregar

- Inspeccionar versión PHP/Laravel; ejecutar lint PHP en los archivos cambiados si existe PHP.
- Ejecutar route:list --path=api -v y confirmar protección real y ausencia de duplicados públicos; revisar web con auth y CSRF.
- Comprobar que todas las entidades auditadas heredan ModelBase, que sus create incluyen integer de auditoría y deleted_at, y que ninguna entrada del cliente puede fijar los responsables.
- Usar una base de pruebas separada. Nunca configurar RefreshDatabase contra la BD real del estudiante ni correr migrate:fresh sin consentimiento.
- Crear con usuario A, actualizar con B y borrar con A: created_by=A, updated_by=B, deleted_by=A, deleted_at no null. El listado activo excluye la fila; restaurar con B limpia deleted_by/deleted_at y actualiza updated_by=B. Evitar IDs asumidos como 1.
- Sin token, API retorna 401 y no escribe; token revocado/vencido también. Si hay policies probar 403 para usuario sin permiso. El actor se resuelve con token válido; enviar created_by de otro usuario no altera la atribución.
- Probar validaciones 422, unique en actualización ignorando el modelo actual, inexistente 404, delete 204 sin cuerpo. Las FK deben apuntar a registros activos autorizados.
- Probar cardinalidades y restricciones SQL: FK válida, unique de 1:1, FK no unique de 1:N, pareja única N:M. Probar que SoftDeletes no activa cascadas físicas.
- Listado: más filas que per_page, búsqueda por cada campo permitido, filtro aislado y combinado, reset a página 1, parámetros preservados al paginar, vacío, error y solicitudes rápidas fuera de orden. Probar con/sin JS y uso por teclado. Revisar que ninguna tabla de datos haya quedado sin filtro, búsqueda o paginación.
- Comparar web/API: misma regla de negocio, filtros, permisos y persistencia. JSON paginado con metadatos; SSR con parcial HTML segura.
- Validar JSON Postman y placeholders; ejecutar pruebas reales cuando sea posible. Nunca afirmar una ejecución de Postman, navegador o PHPUnit que no se realizó.
- Compilar frontend con las dependencias reales (npm ci solo con lockfile válido). No instalar paquetes innecesarios.
- Si se pidieron factories/seeders, probar su ejecución local autorizada y las relaciones generadas; verificar actor explícito y limpieza del contexto sin desactivar eventos de auditoría.

## Pruebas representativas para la skill

1. «Crea CRUD de Libro con título, ISBN y categoría; no quiero datos ficticios»: no preguntar otra vez por datos; generar entidad auditada, relación de categoría, SSR, API, tabla dinámica y filtro categoría.
2. «Crea CRUD de Proveedor con nombre y teléfono»: preguntar por seeder/factory y ofrecer filtro por fecha, sin inventar estado. Mientras se espera, avanzar en funcionalidad sin generar datos.
3. «Agrega inscripción de Persona en Curso con auditoría de eliminación»: modelar Inscripcion con ModelBase; no usar detach como soft delete auditado; exponer API de inscripción.
4. «Agrega búsqueda al módulo ya existente»: conservar contratos, autenticación y datos; reutilizar consulta web/API; no recrear proyecto ni tablas.
5. «Escribe el esquema original sin borrar mis datos»: editar el archivo, no ejecutar reset/fresh; explicar que falta aplicar la estrategia de BD.

## Informe final del agente

Indicar archivos y comportamiento resultante, decisión de seeder/factory, relaciones, rutas y colección, pruebas realizadas y comandos pendientes. Distinguir validación estática, pruebas de aplicación y prueba real de interfaz. No decir «todo funciona» sin evidencia. Si faltan PHP/MySQL/npm o credenciales, declarar qué verificación no se pudo ejecutar y dar el comando para completarla.
