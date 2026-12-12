# Auditoría y cardinalidades

## Esquema de cada entidad de negocio

Dentro de su migración create original:

```php
$table->id();
// Campos de negocio y claves de relaciones.
$table->integer('created_by');
$table->integer('deleted_by')->nullable();
$table->integer('updated_by')->nullable();
$table->timestamps();
$table->softDeletes();
```

Mantener estos responsables como integer sin FK, según la clase. Las FK de negocio hacia id() usan foreignId o unsignedBigInteger compatible; no usar integer para una FK hacia BIGINT UNSIGNED. No añadir default 1/0 ni atribuir registros anteriores al administrador sin evidencia. Un create previo ya ejecutado requiere reconstrucción autorizada o una estrategia acordada para aplicarlo; no borrar automáticamente.

## ModelBase y eventos

Leer assets/ModelBase.php como referencia de la guía. Cada hijo define $table explícito si hay pluralización en español y $fillable solo con campos de negocio. User sigue extendiendo Authenticatable con HasApiTokens cuando usa Sanctum. No cambiar User a ModelBase. Conservar booted de la base; un hijo que lo sobrescriba debe invocar parent::booted().

creating asigna created_by y limpia los responsables futuros. updating cambia updated_by siempre, sin save recursivo. deleting guarda deleted_by con saveQuietly para evitar atribuir el borrado como edición. Esa escritura puede actualizar updated_at. restoring limpia deleted_by y su save provoca updating, atribuyendo la restauración al último editor. Esto no es una bitácora completa ni un sistema contra manipulación directa de la BD.

Todas las eliminaciones auditadas se realizan desde una instancia recién recuperada dentro de DB::transaction y con lockForUpdate. Comprobar false para que un listener que cancele el borrado revierta el cambio de deleted_by. Patrón del servicio:

```php
return DB::transaction(function () use ($id) {
    $modelo = Producto::lockForUpdate()->findOrFail($id);
    if ($modelo->delete() === false) {
        throw new \RuntimeException('No se pudo eliminar el registro.');
    }
    return true;
});
```

Restaurar con onlyTrashed()->lockForUpdate()->findOrFail dentro de transacción y comprobar restore() !== false. No exponer forceDelete en la práctica. No usar query update/delete, DB::table, insert/upsert, restore masivo ni métodos quiet desde controladores para entidades auditadas. saveQuietly solo se usa internamente para deleted_by. No salvar cambios de negocio pendientes al borrar: recuperar de nuevo la instancia.

Auth::id() debe provenir de la sesión o guard resuelto por auth:sanctum. Si no hay usuario, fallar la escritura auditada de forma explícita; no atribuir a otra cuenta. En seeders/factories autorizados, configurar temporalmente el actor con Auth::setUser($usuarioDePrueba) en try/finally y limpiar el contexto con Auth::forgetGuards(). Crear ese usuario real antes de los datos. No persistir actores en variables static/globales entre peticiones o jobs. No incluir campos de auditoría en validated, fillable ni factories; la base los completa.

## Cardinalidades

| Regla | Migración | Modelos |
|---|---|---|
| Persona puede tener 0..1 Perfil; Perfil exige 1 Persona | perfiles.persona_id foreignId, constrained('personas'), unique, NOT NULL | Persona hasOne; Perfil belongsTo |
| Persona puede tener 0..N Teléfono; Teléfono exige 1 Persona | telefonos.persona_id FK sin unique | Persona hasMany; Telefono belongsTo |
| Persona 0..N Curso y Curso 0..N Persona | curso_persona con persona_id y curso_id, unique de la pareja | belongsToMany en ambos lados con tabla/claves explícitas |

Una FK NOT NULL exige padre para el hijo, pero no obliga al padre a tener hijos. nullable significa que el hijo puede no tener padre. unique en la FK limita el máximo, no el mínimo. hasOne sin unique no garantiza 1:1 en SQL. N:1 es la inversa de 1:N.

Para cada relación pedir opcionalidad y comportamiento al borrar si no se conocen. Usar restrictOnDelete por defecto para borrado físico; no confundir con soft delete. No borrar hijos ni sincronizar en cascada sin regla de negocio. Los scopes de SoftDeletes ocultan modelos borrados, no eliminan sus hijos ni filas pivote.

En pivote simple, attach/detach/sync no disparan eventos de ModelBase. Si la asociación necesita auditoría/SoftDeletes (por ejemplo matrícula), crear un modelo de negocio Inscripcion extendiendo ModelBase con sus columnas; no usar detach para borrarla y no afirmar que una pivote hereda auditoría. Si la pivote permanece simple, informar su excepción y mantener timestamps y unique compuesto. No duplicar los eventos ni simular auditoría por usuario_id recibido.

Los unique siguen incluyendo filas soft-deleted. Conservar esa regla salvo decisión explícita distinta; ofrecer restaurar antes de duplicar. Para relaciones recibidas en formularios usar validación exists acotada a deleted_at null (si aplica), consulta de modelo activo y autorización. Una FK o exists SQL normal no detecta si el padre está borrado suavemente.

## Fuente

https://laravel.com/docs/13.x/eloquent
https://laravel.com/docs/13.x/eloquent-relationships
https://laravel.com/docs/13.x/migrations

Al restaurar una entidad de asociación, validar también que sus padres sigan activos y autorizados; la existencia física de una FK no basta. Respetar límites únicos y transacciones al restaurar. No reactivar una inscripción hacia Persona o Curso borrados sin una regla explícita.
