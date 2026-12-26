<?php

use App\Actions\ResolveHomeRoute;
use App\Http\Controllers\Auth\ChangePasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Modules\AdminCloseAccountController;
use App\Http\Controllers\Modules\AdminController;
use App\Http\Controllers\Modules\AdmissionController;
use App\Http\Controllers\Modules\AlmacenController;
use App\Http\Controllers\Modules\AnalisisController;
use App\Http\Controllers\Modules\CajaController;
use App\Http\Controllers\Modules\CashShiftController;
use App\Http\Controllers\Modules\CirugiaController;
use App\Http\Controllers\Modules\CitasController;
use App\Http\Controllers\Modules\CloseAccountController;
use App\Http\Controllers\Modules\ConsultaAppointmentController;
use App\Http\Controllers\Modules\ConsultaController;
use App\Http\Controllers\Modules\ConsultaTransferController;
use App\Http\Controllers\Modules\ConsultaWalkInController;
use App\Http\Controllers\Modules\CuadreController;
use App\Http\Controllers\Modules\CxcController;
use App\Http\Controllers\Modules\DoctoresController;
use App\Http\Controllers\Modules\EmergenciaController;
use App\Http\Controllers\Modules\EmergencyApplicationController;
use App\Http\Controllers\Modules\EmergencyCareController;
use App\Http\Controllers\Modules\EmergencyConfigController;
use App\Http\Controllers\Modules\EmergencyInstructionController;
use App\Http\Controllers\Modules\EntradaController;
use App\Http\Controllers\Modules\ExpenseCategoryController;
use App\Http\Controllers\Modules\ExpenseController;
use App\Http\Controllers\Modules\FacturasController;
use App\Http\Controllers\Modules\FarmaciaController;
use App\Http\Controllers\Modules\HabsController;
use App\Http\Controllers\Modules\ImgcatController;
use App\Http\Controllers\Modules\ImgController;
use App\Http\Controllers\Modules\ImpresosController;
use App\Http\Controllers\Modules\InicioController;
use App\Http\Controllers\Modules\InternamientoController;
use App\Http\Controllers\Modules\InvoiceController;
use App\Http\Controllers\Modules\LabController;
use App\Http\Controllers\Modules\LabOrderController;
use App\Http\Controllers\Modules\PacientesController;
use App\Http\Controllers\Modules\PaymentController;
use App\Http\Controllers\Modules\PrescriptionController;
use App\Http\Controllers\Modules\RegistroController;
use App\Http\Controllers\Modules\ResultCodeController;
use App\Http\Controllers\Modules\StudyCategoryController;
use App\Http\Controllers\Modules\StudyOrderController;
use App\Http\Controllers\Modules\SupplierController;
use App\Http\Controllers\Modules\SurgeryCatalogController;
use App\Http\Controllers\Modules\TableroController;
use App\Http\Controllers\Modules\TemaController;
use App\Http\Controllers\Modules\TurnosController;
use App\Http\Controllers\Portal\PortalAccessController;
use App\Http\Controllers\Portal\PortalResultsController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Root redirect
Route::get('/', fn (Request $request, ResolveHomeRoute $resolveHomeRoute) => $request->user()
    ? redirect($resolveHomeRoute->handle($request->user()))
    : redirect()->route('login'));

// Auth routes
// Portal de resultados: public, for patients, with its own session (the code
// of the invoice) and independent of the staff authentication
Route::prefix('/resultados')->middleware('portal.headers')->group(function () {
    Route::get('/', [PortalAccessController::class, 'show'])->name('portal');
    Route::post('/acceso', [PortalAccessController::class, 'store'])->name('portal.access');
    Route::post('/salir', [PortalAccessController::class, 'logout'])->name('portal.logout');

    Route::middleware('portal.session')->group(function () {
        Route::get('/mis-resultados', [PortalResultsController::class, 'index'])->name('portal.results');
        Route::get('/todos.pdf', [PortalResultsController::class, 'all'])->name('portal.all');
        Route::get('/estudio/{item}', [PortalResultsController::class, 'show'])->where('item', '(lab|img)-[0-9]+')->name('portal.study');
        Route::get('/estudio/{item}/pdf', [PortalResultsController::class, 'pdf'])->where('item', '(lab|img)-[0-9]+')->name('portal.study.pdf');
        Route::get('/estudio/{item}/imagen/{n}', [PortalResultsController::class, 'image'])
            ->where(['item' => 'img-[0-9]+', 'n' => '[0-9]+'])
            ->name('portal.study.image');
    });
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

Route::middleware('auth')->post('/logout', [LoginController::class, 'destroy'])->name('logout');

// Password change required
Route::middleware('auth')->group(function () {
    Route::get('/password/change-required', [ChangePasswordController::class, 'create'])->name('password.change-required');
    Route::post('/password/change-required', [ChangePasswordController::class, 'store'])->name('password.change-required.store');
});

// App modules – all require auth + ensure password changed
Route::middleware(['auth', 'ensure.password.changed'])->group(function () {

    // Landing for users without any module (ADR-026); anyone with a module goes to their home
    Route::get('/sin-modulos', function (Request $request, ResolveHomeRoute $resolveHomeRoute) {
        $home = $resolveHomeRoute->handle($request->user());

        return $home === route('sin-modulos', absolute: false)
            ? Inertia::render('sin-modulos/index')
            : redirect($home);
    })->name('sin-modulos');

    // General
    Route::get('/inicio', [InicioController::class, 'index'])
        ->middleware('permission:module.inicio.access')
        ->name('inicio');

    // Recepcion
    Route::prefix('/tablero')->middleware('permission:module.tablero.access')->group(function () {
        Route::get('/', [TableroController::class, 'index'])->name('tablero');
        Route::post('/turnos', [TurnosController::class, 'store'])->name('turnos.store');
        Route::patch('/turnos/{turn}/status', [TurnosController::class, 'updateStatus'])->name('turnos.status');
        Route::patch('/turnos/{turn}/reorder', [TurnosController::class, 'reorder'])->name('turnos.reorder');
    });

    // Doctor queue – "Llamar siguiente" (sidebar card)
    Route::post('/turnos/llamar-siguiente', [TurnosController::class, 'callNext'])->name('turnos.call-next');

    // Pacientes – listing and detail panel
    Route::prefix('/pacientes')->middleware('permission:module.pacientes.access')->group(function () {
        Route::get('/', [PacientesController::class, 'index'])->name('pacientes');
        Route::get('/buscar', [PacientesController::class, 'search'])->name('pacientes.buscar');
        Route::get('/{patient}', [PacientesController::class, 'show'])->whereNumber('patient')->name('pacientes.show');
    });

    // Registro – unified search + register + turn creation
    Route::prefix('/registro')->middleware('permission:module.registro.access')->group(function () {
        Route::get('/', [RegistroController::class, 'create'])->name('registro');
        Route::post('/', [RegistroController::class, 'store'])->name('registro.store');

        // Register patient without creating a turn
        Route::post('/pacientes', [RegistroController::class, 'storePatient'])->name('registro.pacientes.store');

        // Patient search endpoint (shared with /citas)
        Route::get('/pacientes/buscar', [PacientesController::class, 'search'])->name('registro.pacientes.buscar');

        // Exact-match existence check by document hash
        Route::get('/pacientes/existe', [PacientesController::class, 'exists'])->name('registro.pacientes.exists');

        // Patient edit – accessible from Pacientes sheet
        Route::get('/pacientes/{patient}/editar', [RegistroController::class, 'edit'])->name('registro.pacientes.edit');
        Route::put('/pacientes/{patient}', [RegistroController::class, 'update'])->name('registro.pacientes.update');
    });

    Route::prefix('/citas')->middleware('permission:module.citas.access')->group(function () {
        Route::get('/', [CitasController::class, 'index'])->name('citas');
        Route::get('/pacientes/buscar', [PacientesController::class, 'search'])->name('citas.pacientes.buscar');
        Route::post('/', [CitasController::class, 'store'])->name('citas.store');
        Route::put('/{appointment}', [CitasController::class, 'update'])->name('citas.update');
        Route::patch('/{appointment}/status', [CitasController::class, 'updateStatus'])->name('citas.status');
        Route::delete('/{appointment}', [CitasController::class, 'cancel'])->name('citas.cancel');
    });

    // Atencion clinica – requires module.consulta.access AND an active linked doctor
    Route::prefix('/consulta')->middleware('attend-patients')->group(function () {
        Route::get('/', [ConsultaController::class, 'index'])->name('consulta');
        Route::post('/', [ConsultaController::class, 'store'])->name('consulta.store');
        // «Atender paciente»: a new or existing patient, straight into consultation
        Route::post('/atender', [ConsultaWalkInController::class, 'store'])->name('consulta.atender');
        Route::get('/pacientes/buscar', [PacientesController::class, 'search'])->name('consulta.pacientes.buscar');
        Route::post('/turnos/{turn}/alta', [ConsultaController::class, 'discharge'])->name('consulta.discharge');
        Route::post('/turnos/{turn}/estudios', [StudyOrderController::class, 'storeFromTurn'])->name('consulta.estudios.store');
        Route::get('/turnos/{turn}/estudios/imprimir', [StudyOrderController::class, 'printFromTurn'])->name('consulta.estudios.print');
        Route::post('/turnos/{turn}/emergencia', [ConsultaTransferController::class, 'toEmergency'])->name('consulta.emergencia');
        Route::post('/turnos/{turn}/cita', [ConsultaAppointmentController::class, 'store'])->name('consulta.cita');
        Route::patch('/antecedentes/{patient}', [ConsultaController::class, 'updateAntecedents'])->name('consulta.antecedentes');
        // Prescriptions
        Route::post('/turnos/{turn}/receta', [PrescriptionController::class, 'store'])->name('consulta.receta.store');
        Route::put('/turnos/{turn}/receta', [PrescriptionController::class, 'update'])->name('consulta.receta.update');
        Route::get('/recetas/{prescription}/imprimir', [PrescriptionController::class, 'print'])->name('consulta.receta.print');
    });

    Route::prefix('/emergencia')->middleware('permission:module.emergencia.access')->group(function () {
        Route::get('/', [EmergenciaController::class, 'index'])->name('emergencia');
        Route::get('/ingreso', [EmergenciaController::class, 'create'])->name('emergencia.ingreso');
        Route::post('/ingreso', [EmergenciaController::class, 'store'])->name('emergencia.ingreso.store');
        Route::get('/pacientes/buscar', [EmergenciaController::class, 'searchPatients'])->name('emergencia.pacientes.buscar');
        Route::get('/{emergency}', [EmergenciaController::class, 'show'])->whereNumber('emergency')->name('emergencia.show');
        Route::post('/{emergency}/signos-vitales', [EmergencyCareController::class, 'storeVitals'])->name('emergencia.vitals.store');
        Route::post('/{emergency}/instrucciones', [EmergencyInstructionController::class, 'store'])->name('emergencia.instructions.store');
        Route::post('/{emergency}/aplicaciones', [EmergencyCareController::class, 'storeApplication'])->name('emergencia.applications.store');
        Route::put('/{emergency}/aplicaciones/{application}', [EmergencyApplicationController::class, 'update'])->scopeBindings()->name('emergencia.applications.update');
        Route::post('/{emergency}/aplicaciones/{application}/anular', [EmergencyApplicationController::class, 'void'])->scopeBindings()->name('emergencia.applications.void');
        Route::post('/{emergency}/alta', [EmergencyCareController::class, 'discharge'])->name('emergencia.discharge');
        Route::post('/{emergency}/estudios', [StudyOrderController::class, 'storeFromEmergency'])->name('emergencia.estudios.store');
        Route::patch('/{emergency}/cubiculo', [EmergencyCareController::class, 'moveCubicle'])->name('emergencia.cubicle');
    });

    Route::prefix('/internamiento')->middleware('permission:module.internamiento.access')->group(function () {
        Route::get('/', [InternamientoController::class, 'index'])->name('internamiento');
        Route::get('/pacientes/buscar', [PacientesController::class, 'search'])->name('internamiento.pacientes.buscar');
        Route::post('/ingresos', [InternamientoController::class, 'admit'])->name('internamiento.admit');
        Route::get('/{admission}', [AdmissionController::class, 'show'])->whereNumber('admission')->name('internamiento.show');
        Route::post('/{admission}/traslado', [InternamientoController::class, 'move'])->name('internamiento.move');
        Route::post('/{admission}/aplicaciones', [AdmissionController::class, 'storeApplication'])->name('internamiento.applications.store');
        Route::post('/{admission}/signos-vitales', [AdmissionController::class, 'storeVitals'])->name('internamiento.vitals.store');
        Route::post('/{admission}/notas', [AdmissionController::class, 'storeNote'])->name('internamiento.notes.store');
        Route::post('/{admission}/estudios', [StudyOrderController::class, 'storeFromAdmission'])->name('internamiento.estudios.store');
        Route::post('/{admission}/alta', [AdmissionController::class, 'discharge'])->name('internamiento.discharge');
        Route::post('/camas/{bed}/lista', [InternamientoController::class, 'bedReady'])->name('internamiento.beds.ready');
    });

    Route::prefix('/cirugia')->middleware('permission:module.cirugia.access')->group(function () {
        Route::get('/', [CirugiaController::class, 'index'])->name('cirugia');
        Route::get('/pacientes/buscar', [PacientesController::class, 'search'])->name('cirugia.pacientes.buscar');
        Route::post('/', [CirugiaController::class, 'store'])->name('cirugia.store');
        Route::put('/{surgery}', [CirugiaController::class, 'reschedule'])->name('cirugia.reschedule');
        Route::post('/{surgery}/cancelar', [CirugiaController::class, 'cancel'])->name('cirugia.cancel');
        Route::post('/{surgery}/avanzar', [CirugiaController::class, 'advance'])->name('cirugia.advance');
    });

    // Servicios
    Route::prefix('/laboratorio')->middleware('permission:module.lab.access')->group(function () {
        Route::get('/', [LabController::class, 'index'])->name('lab');
        Route::get('/ordenes/{order}', [LabController::class, 'show'])->name('lab.orders.show');
        Route::post('/ordenes/{order}/facturar', [LabController::class, 'bill'])->name('lab.orders.bill');
        Route::post('/ordenes/{order}/muestra', [LabController::class, 'sample'])->name('lab.orders.sample');
        Route::post('/ordenes/{order}/resultados', [LabController::class, 'saveResults'])->name('lab.orders.results');
        Route::post('/ordenes/{order}/validar', [LabController::class, 'validateResults'])->name('lab.orders.validate');
        Route::post('/ordenes/{order}/entregar', [LabController::class, 'deliver'])->name('lab.orders.deliver');
    });

    Route::prefix('/imagenes')->middleware('permission:module.img.access')->group(function () {
        Route::get('/', [ImgController::class, 'index'])->name('img');
        Route::get('/ordenes/{order}', [ImgController::class, 'show'])->name('img.orders.show');
        Route::post('/ordenes/{order}/facturar', [ImgController::class, 'bill'])->name('img.orders.bill');
        Route::post('/ordenes/{order}/realizado', [ImgController::class, 'perform'])->name('img.orders.perform');
        Route::post('/ordenes/{order}/informe', [ImgController::class, 'saveReport'])->name('img.orders.report');
        Route::post('/ordenes/{order}/firmar', [ImgController::class, 'sign'])->name('img.orders.sign');
        Route::post('/ordenes/{order}/entregar', [ImgController::class, 'deliver'])->name('img.orders.deliver');
        Route::post('/ordenes/{order}/adjuntos', [ImgController::class, 'upload'])->name('img.orders.attachments');
        Route::delete('/adjuntos/{attachment}', [ImgController::class, 'removeAttachment'])->name('img.attachments.destroy');
    });
    // Printed by the lab and imaging staff, and from Emergencia once the results are ready
    Route::get('/laboratorio/ordenes/{order}/imprimir', [LabController::class, 'print'])->name('lab.orders.print');
    Route::get('/imagenes/ordenes/{order}/imprimir', [ImgController::class, 'print'])->name('img.orders.print');
    // Also from Consulta and Emergencia: cancel an order not performed and see its files
    Route::post('/imagenes/ordenes/{order}/cancelar', [ImgController::class, 'cancel'])->name('img.orders.cancel');
    Route::get('/imagenes/adjuntos/{attachment}', [ImgController::class, 'download'])->name('img.attachments.show');

    Route::get('/impresos', [ImpresosController::class, 'index'])
        ->middleware('permission:module.impresos.access')
        ->name('impresos');

    // Caja
    Route::get('/facturacion', [CajaController::class, 'index'])
        ->middleware('permission:module.caja.access')
        ->name('caja');
    Route::prefix('/facturacion')->middleware('permission:module.caja.access')->group(function () {
        Route::post('/cuentas/{account}/facturar', [InvoiceController::class, 'store'])->name('caja.invoices.store');
        Route::post('/cuentas/{account}/cerrar', [CloseAccountController::class, 'store'])->name('caja.accounts.close');
        Route::post('/cuentas/{account}/cierre-administrativo', [AdminCloseAccountController::class, 'store'])->name('caja.accounts.admin-close');
        Route::post('/facturas/{invoice}/anular', [InvoiceController::class, 'void'])->name('caja.invoices.void');
        Route::post('/facturas/{invoice}/pagos', [PaymentController::class, 'store'])->name('caja.payments.store');
        Route::post('/recibos/{receipt}/anular', [PaymentController::class, 'void'])->name('caja.receipts.void');
        Route::get('/recibos/{receipt}/imprimir', [PaymentController::class, 'print'])->name('caja.receipts.print');
    });

    // Printed in caja, and in the lab and imaging for the invoices of their studies
    Route::get('/facturacion/facturas/{invoice}/imprimir', [InvoiceController::class, 'print'])->name('caja.invoices.print');

    // A new results portal code (lost code), from caja or recepción
    Route::post('/facturacion/facturas/{invoice}/codigo-resultados', [ResultCodeController::class, 'regenerate'])
        ->middleware('permission:module.caja.access|module.pacientes.access')
        ->name('caja.invoices.result-code');

    Route::get('/facturas', [FacturasController::class, 'index'])
        ->middleware('permission:module.caja.access')
        ->name('facturas');
    Route::get('/facturas/exportar', [FacturasController::class, 'export'])
        ->middleware('permission:module.caja.access')
        ->name('facturas.export');

    Route::get('/cuentas-por-cobrar', [CxcController::class, 'index'])
        ->middleware('permission:module.cxc.access')
        ->name('cxc');

    Route::get('/cuadre-de-caja', [CuadreController::class, 'index'])
        ->middleware('permission:module.cuadre.access')
        ->name('cuadre');

    // Cash register shift: open and withdraw from Caja, close from Cuadre
    Route::post('/caja/turno', [CashShiftController::class, 'open'])
        ->middleware('permission:module.caja.access')
        ->name('caja.turno.open');
    Route::post('/caja/turno/retiros', [CashShiftController::class, 'withdraw'])
        ->middleware('permission:module.caja.access')
        ->name('caja.turno.withdraw');
    Route::post('/cuadre-de-caja/cerrar', [CashShiftController::class, 'close'])
        ->middleware('permission:module.cuadre.access')
        ->name('cuadre.close');
    Route::get('/cuadre-de-caja/dia', [CuadreController::class, 'day'])
        ->middleware('permission:module.cuadre.access')
        ->name('cuadre.day');
    Route::get('/cuadre-de-caja/turnos/{shift}/reporte', [CuadreController::class, 'report'])
        ->middleware('permission:module.cuadre.access')
        ->name('cuadre.report');

    // Venta de medicamentos from Inicio, charged in the seller's own shift
    Route::prefix('/farmacia')->middleware('permission:farmacia.vender')->group(function () {
        Route::get('/productos', [FarmaciaController::class, 'products'])->name('farmacia.productos');
        Route::post('/ventas', [FarmaciaController::class, 'sell'])->name('farmacia.ventas');
    });

    // Caja › Gastos: caja records cash from its shift; categories need gastos.administrar
    Route::prefix('/gastos')->middleware('permission:module.gastos.access')->group(function () {
        Route::get('/', [ExpenseController::class, 'index'])->name('gastos');
        Route::post('/', [ExpenseController::class, 'store'])->name('gastos.store');
        Route::get('/exportar', [ExpenseController::class, 'export'])->name('gastos.export');
        Route::put('/{expense}', [ExpenseController::class, 'update'])->name('gastos.update');
        Route::post('/{expense}/anular', [ExpenseController::class, 'void'])->middleware('permission:gastos.administrar')->name('gastos.void');
        Route::middleware('permission:gastos.administrar')->prefix('/categorias')->group(function () {
            Route::post('/', [ExpenseCategoryController::class, 'store'])->name('gastos.categorias.store');
            Route::put('/{category}', [ExpenseCategoryController::class, 'update'])->name('gastos.categorias.update');
            Route::post('/{category}/mover', [ExpenseCategoryController::class, 'move'])->name('gastos.categorias.move');
            Route::delete('/{category}', [ExpenseCategoryController::class, 'destroy'])->name('gastos.categorias.destroy');
        });
    });

    // Laboratorio: cancel an order (Consulta, Emergencia or Laboratorio)
    Route::post('/laboratorio/ordenes/{order}/cancelar', [LabOrderController::class, 'cancel'])->name('lab.orders.cancel');

    // Inventario
    Route::prefix('/almacen')->middleware('permission:module.almacen.access')->group(function () {
        Route::get('/', [AlmacenController::class, 'index'])->name('almacen');
        Route::put('/articulos/{item}', [AlmacenController::class, 'update'])->name('almacen.items.update');
        Route::get('/proveedores', [SupplierController::class, 'index'])->name('almacen.suppliers');
        Route::post('/proveedores', [SupplierController::class, 'store'])->name('almacen.suppliers.store');
        Route::put('/proveedores/{supplier}', [SupplierController::class, 'update'])->name('almacen.suppliers.update');
    });

    Route::prefix('/entrada-mercancia')->middleware('permission:module.entrada.access')->group(function () {
        Route::get('/', [EntradaController::class, 'index'])->name('entrada');
        Route::post('/', [EntradaController::class, 'store'])->name('entrada.store');
    });

    // Administracion
    Route::prefix('/admin/cirugias')->middleware('permission:module.admin.access')->group(function () {
        Route::get('/', [SurgeryCatalogController::class, 'index'])->name('admin.cirugias');
        Route::post('/', [SurgeryCatalogController::class, 'storeProcedure'])->name('admin.cirugias.store');
        Route::put('/{procedure}', [SurgeryCatalogController::class, 'updateProcedure'])->name('admin.cirugias.update');
        Route::post('/quirofanos', [SurgeryCatalogController::class, 'storeRoom'])->name('admin.cirugias.rooms.store');
        Route::put('/quirofanos/{room}', [SurgeryCatalogController::class, 'updateRoom'])->name('admin.cirugias.rooms.update');
    });

    Route::prefix('/admin/emergencia')->middleware('permission:module.admin.access')->group(function () {
        Route::get('/', [EmergencyConfigController::class, 'index'])->name('admin.emergencia');
        Route::put('/cargo', [EmergencyConfigController::class, 'updateFee'])->name('admin.emergencia.fee');
        Route::post('/cubiculos', [EmergencyConfigController::class, 'storeCubicle'])->name('admin.emergencia.cubicles.store');
        Route::put('/cubiculos/{cubicle}', [EmergencyConfigController::class, 'updateCubicle'])->name('admin.emergencia.cubicles.update');
    });

    Route::prefix('/admin/usuarios')->middleware('permission:module.admin.access')->group(function () {
        Route::get('/', [AdminController::class, 'index'])->name('admin');
        Route::post('/', [AdminController::class, 'store'])->name('admin.users.store');
        Route::put('/{user}', [AdminController::class, 'update'])->name('admin.users.update');
        Route::patch('/{user}/toggle', [AdminController::class, 'toggleActive'])->name('admin.users.toggle');
        Route::patch('/{user}/password', [AdminController::class, 'changePassword'])->name('admin.users.password');
    });

    Route::prefix('/admin/doctores')->middleware('permission:module.doctores.access')->group(function () {
        Route::get('/', [DoctoresController::class, 'index'])->name('doctores');
        Route::post('/especialidades', [DoctoresController::class, 'storeSpecialty'])->name('doctores.specialties.store');
        Route::put('/especialidades/{specialty}', [DoctoresController::class, 'updateSpecialty'])->name('doctores.specialties.update');
        Route::post('/', [DoctoresController::class, 'storeDoctor'])->name('doctores.store');
        Route::put('/{doctor}', [DoctoresController::class, 'updateDoctor'])->name('doctores.update');
        Route::patch('/{doctor}/toggle', [DoctoresController::class, 'toggleDoctor'])->name('doctores.toggle');
        Route::post('/{doctor}/reset-password', [DoctoresController::class, 'resetDoctorPassword'])->name('doctores.reset-password');
    });

    Route::prefix('/admin/analisis')->middleware('permission:module.analisis.access')->group(function () {
        Route::get('/', [AnalisisController::class, 'index'])->name('analisis');
        Route::post('/', [AnalisisController::class, 'store'])->name('analisis.store');
        Route::put('/{test}', [AnalisisController::class, 'update'])->name('analisis.update');
        Route::post('/categorias', [StudyCategoryController::class, 'store'])->defaults('kind', 'laboratorio')->name('analisis.categorias.store');
        Route::put('/categorias/{category}', [StudyCategoryController::class, 'update'])->defaults('kind', 'laboratorio')->name('analisis.categorias.update');
        Route::post('/categorias/{category}/mover', [StudyCategoryController::class, 'move'])->defaults('kind', 'laboratorio')->name('analisis.categorias.move');
        Route::delete('/categorias/{category}', [StudyCategoryController::class, 'destroy'])->defaults('kind', 'laboratorio')->name('analisis.categorias.destroy');
    });

    Route::prefix('/admin/imagenes-catalogo')->middleware('permission:module.imgcat.access')->group(function () {
        Route::get('/', [ImgcatController::class, 'index'])->name('imgcat');
        Route::post('/', [ImgcatController::class, 'store'])->name('imgcat.store');
        Route::put('/{study}', [ImgcatController::class, 'update'])->name('imgcat.update');
        Route::post('/modalidades', [StudyCategoryController::class, 'store'])->defaults('kind', 'imagen')->name('imgcat.modalidades.store');
        Route::put('/modalidades/{category}', [StudyCategoryController::class, 'update'])->defaults('kind', 'imagen')->name('imgcat.modalidades.update');
        Route::post('/modalidades/{category}/mover', [StudyCategoryController::class, 'move'])->defaults('kind', 'imagen')->name('imgcat.modalidades.move');
        Route::delete('/modalidades/{category}', [StudyCategoryController::class, 'destroy'])->defaults('kind', 'imagen')->name('imgcat.modalidades.destroy');
    });

    Route::prefix('/admin/habitaciones')->middleware('permission:module.habs.access')->group(function () {
        Route::get('/', [HabsController::class, 'index'])->name('habs');
        Route::post('/tipos', [HabsController::class, 'storeType'])->name('habs.types.store');
        Route::put('/tipos/{type}', [HabsController::class, 'updateType'])->name('habs.types.update');
        Route::delete('/tipos/{type}', [HabsController::class, 'destroyType'])->name('habs.types.destroy');
        Route::post('/', [HabsController::class, 'storeRoom'])->name('habs.rooms.store');
        Route::put('/{room}', [HabsController::class, 'updateRoom'])->name('habs.rooms.update');
        Route::post('/{room}/camas', [HabsController::class, 'addBed'])->name('habs.beds.store');
        Route::delete('/camas/{bed}', [HabsController::class, 'removeBed'])->name('habs.beds.destroy');
    });

    Route::get('/admin/tema', [TemaController::class, 'index'])
        ->middleware('permission:module.tema.access')
        ->name('tema');
});

// Dev-only component gallery
if (app()->environment('local')) {
    Route::inertia('/dev/components', 'dev/components')->name('dev.components');
}
