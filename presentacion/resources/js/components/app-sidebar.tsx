import { Link, usePage } from '@inertiajs/react';
import {
    ArrowLeftRight,
    Ban,
    Banknote,
    Boxes,
    ChartPie,
    Contact,
    Scale,
    Building2,
    BadgeCheck,
    BookOpenText,
    CalendarClock,
    CalendarDays,
    ClipboardList,
    Car,
    ChartColumn,
    Coins,
    DoorOpen,
    FileDown,
    HandCoins,
    Home,
    IdCard,
    Inbox,
    Landmark,
    LayoutGrid,
    MessageSquareText,
    PiggyBank,
    QrCode,
    Receipt,
    ReceiptText,
    ScrollText,
    Send,
    ShieldCheck,
    Settings2,
    SlidersHorizontal,
    Target,
    TrendingUp,
    TriangleAlert,
    UserCheck,
    Users,
    Vault,
    Wallet,
} from 'lucide-react';
import AjusteController from '@/actions/Patronato/Presentacion/Controllers/AjusteController';
import AutorizadoFrecuenteController from '@/actions/Patronato/Presentacion/Controllers/AutorizadoFrecuenteController';
import AnulacionController from '@/actions/Patronato/Presentacion/Controllers/AnulacionController';
import BitacoraAccesosController from '@/actions/Patronato/Presentacion/Controllers/BitacoraAccesosController';
import CajaController from '@/actions/Patronato/Presentacion/Controllers/CajaController';
import CarnetController from '@/actions/Patronato/Presentacion/Controllers/CarnetController';
import CobroController from '@/actions/Patronato/Presentacion/Controllers/CobroController';
import GuardiaController from '@/actions/Patronato/Presentacion/Controllers/GuardiaController';
import IncidenciaController from '@/actions/Patronato/Presentacion/Controllers/IncidenciaController';
import EgresoController from '@/actions/Patronato/Presentacion/Controllers/EgresoController';
import EstadoCuentaController from '@/actions/Patronato/Presentacion/Controllers/EstadoCuentaController';
import EstadoCuentaPdfController from '@/actions/Patronato/Presentacion/Controllers/EstadoCuentaPdfController';
import IngresoController from '@/actions/Patronato/Presentacion/Controllers/IngresoController';
import InformeFinancieroController from '@/actions/Patronato/Presentacion/Controllers/InformeFinancieroController';
import MedioEntradaController from '@/actions/Patronato/Presentacion/Controllers/MedioEntradaController';
import PagoController from '@/actions/Patronato/Presentacion/Controllers/PagoController';
import PresupuestoController from '@/actions/Patronato/Presentacion/Controllers/PresupuestoController';
import ParametroCobroController from '@/actions/Patronato/Presentacion/Controllers/ParametroCobroController';
import PortalEstadoCuentaController from '@/actions/Patronato/Presentacion/Controllers/PortalEstadoCuentaController';
import PortalQrController from '@/actions/Patronato/Presentacion/Controllers/PortalQrController';
import EscaneoQrController from '@/actions/Patronato/Presentacion/Controllers/EscaneoQrController';
import PortalSolicitudController from '@/actions/Patronato/Presentacion/Controllers/PortalSolicitudController';
import PortalVehiculoController from '@/actions/Patronato/Presentacion/Controllers/PortalVehiculoController';
import PortalTransferenciaController from '@/actions/Patronato/Presentacion/Controllers/PortalTransferenciaController';
import PortalPreautorizacionController from '@/actions/Patronato/Presentacion/Controllers/PortalPreautorizacionController';
import SolicitudCorreccionController from '@/actions/Patronato/Presentacion/Controllers/SolicitudCorreccionController';
import ReporteCobrosController from '@/actions/Patronato/Presentacion/Controllers/ReporteCobrosController';
import ReporteGastosController from '@/actions/Patronato/Presentacion/Controllers/ReporteGastosController';
import ReporteInventarioController from '@/actions/Patronato/Presentacion/Controllers/ReporteInventarioController';
import ReporteMorosidadController from '@/actions/Patronato/Presentacion/Controllers/ReporteMorosidadController';
import ReporteRecaudacionController from '@/actions/Patronato/Presentacion/Controllers/ReporteRecaudacionController';
import ReporteTransferenciasController from '@/actions/Patronato/Presentacion/Controllers/ReporteTransferenciasController';
import ReporteVecinosSaldosController from '@/actions/Patronato/Presentacion/Controllers/ReporteVecinosSaldosController';
import TransferenciaController from '@/actions/Patronato/Presentacion/Controllers/TransferenciaController';
import TurnoController from '@/actions/Patronato/Presentacion/Controllers/TurnoController';
import VerificacionTransferenciaController from '@/actions/Patronato/Presentacion/Controllers/VerificacionTransferenciaController';
import AuditoriaController from '@/actions/Patronato/Presentacion/Controllers/AuditoriaController';
import CuentaController from '@/actions/Patronato/Presentacion/Controllers/CuentaController';
import VehiculoController from '@/actions/Patronato/Presentacion/Controllers/VehiculoController';
import VisitaController from '@/actions/Patronato/Presentacion/Controllers/VisitaController';
import ViviendaController from '@/actions/Patronato/Presentacion/Controllers/ViviendaController';
import ResidencialController from '@/actions/Patronato/Presentacion/Controllers/ResidencialController';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import type { NavGroup, NavItem } from '@/types';

type Opcion = NavItem & { visible: boolean };

type Grupo = Omit<NavGroup, 'items'> & { items: Opcion[] };

export function AppSidebar() {
    const { auth } = usePage().props;

    const permite = (permiso: string) => auth.permisos.includes(permiso);
    const registraVisitas = auth.esGuardia && permite('visitas.registrar');
    const configuraMedios = permite('medios_entrada.registrar');
    const registraFrecuentes = permite('autorizados_frecuentes.registrar');
    const puedeUsarQr = auth.esResidente && permite('portal.registrar');
    // Cada reporte se muestra con las mismas condiciones que exige su ruta
    const veReportes = permite('reportes.ver');

    // Solo se muestran las opciones que el usuario puede usar, agrupadas por tema
    const opciones: (Opcion | Grupo)[] = [
        { title: 'Panel', href: dashboard(), icon: LayoutGrid, visible: true },
        {
            title: 'Mi estado de cuenta',
            href: PortalEstadoCuentaController.index(),
            icon: Wallet,
            visible: auth.esResidente && permite('portal.ver'),
        },
        {
            title: 'Mis reportes',
            href: PortalTransferenciaController.index(),
            icon: ReceiptText,
            visible: auth.esResidente && permite('portal.ver'),
        },
        {
            title: 'Mis vehículos y carnets',
            href: PortalVehiculoController.index(),
            icon: Car,
            visible: auth.esResidente && permite('portal.ver'),
        },
        {
            title: 'Mis solicitudes',
            href: PortalSolicitudController.index(),
            icon: MessageSquareText,
            visible: auth.esResidente && permite('portal.ver'),
        },
        {
            title: 'Reportar transferencia',
            href: PortalTransferenciaController.create(),
            icon: Send,
            visible: auth.esResidente && permite('portal.registrar'),
        },
        {
            title: 'Preautorizar visita',
            href: PortalPreautorizacionController.create(),
            icon: CalendarClock,
            visible: auth.esResidente && permite('portal.registrar'),
        },
        {
            title: 'Residenciales',
            href: ResidencialController.index(),
            icon: Building2,
            visible: auth.esAdminPlataforma,
        },
        {
            title: 'Viviendas',
            href: ViviendaController.index(),
            icon: Home,
            visible: permite('padron.ver'),
        },
        {
            title: 'Solicitudes de corrección',
            href: SolicitudCorreccionController.index(),
            icon: Inbox,
            badge: auth.solicitudesRecibidas,
            visible: permite('solicitudes.ver'),
        },
        {
            title: 'Cobranza',
            icon: Coins,
            items: [
                {
                    title: 'Registrar cobro',
                    href: CobroController.create(),
                    icon: HandCoins,
                    visible: permite('cobros.registrar'),
                },
                {
                    title: 'Registrar transferencia',
                    href: TransferenciaController.create(),
                    icon: Landmark,
                    visible: permite('transferencias.registrar'),
                },
                {
                    title: 'Transferencias por verificar',
                    href: VerificacionTransferenciaController.index(),
                    icon: BadgeCheck,
                    badge: auth.transferenciasPorVerificar,
                    visible: permite('transferencias.verificar'),
                },
                {
                    title: 'Cobros',
                    href: PagoController.index(),
                    icon: Wallet,
                    visible: permite('cobros.ver'),
                },
                {
                    title: 'Estado de cuenta',
                    href: EstadoCuentaController.index(),
                    icon: BookOpenText,
                    visible: permite('cobros.ver'),
                },
                {
                    title: 'Estado de cuenta en PDF',
                    href: EstadoCuentaPdfController.index(),
                    icon: FileDown,
                    visible: permite('estado_cuenta_pdf.ver'),
                },
                {
                    title: 'Anulaciones por aprobar',
                    href: AnulacionController.index(),
                    icon: Ban,
                    badge: auth.anulacionesPendientes,
                    visible: permite('cobros.aprobar'),
                },
                {
                    title: 'Ajustes de saldo',
                    href: AjusteController.index(),
                    icon: Scale,
                    visible: permite('ajustes.aprobar'),
                },
                {
                    title: 'Cierre de caja',
                    href: CajaController.index(),
                    icon: Vault,
                    visible: permite('cajas.registrar'),
                },
                {
                    title: 'Parámetros de cobro',
                    href: ParametroCobroController.index(),
                    icon: SlidersHorizontal,
                    visible: permite('parametros.ver'),
                },
            ],
        },
        {
            title: 'Tesorería',
            icon: Banknote,
            items: [
                {
                    title: 'Ingresos',
                    href: IngresoController.index(),
                    icon: PiggyBank,
                    visible: permite('tesoreria.ver'),
                },
                {
                    title: 'Egresos',
                    href: EgresoController.index(),
                    icon: Receipt,
                    visible: permite('tesoreria.ver'),
                },
                {
                    title: 'Presupuesto',
                    href: PresupuestoController.index(),
                    icon: Target,
                    visible: permite('reportes.ver'),
                },
            ],
        },
        {
            title: 'Reportes',
            icon: ChartColumn,
            items: [
                {
                    title: 'Reporte de cobros',
                    href: ReporteCobrosController.index(),
                    icon: ChartColumn,
                    visible: veReportes,
                },
                {
                    title: 'Recaudación',
                    href: ReporteRecaudacionController.index(),
                    icon: TrendingUp,
                    visible: veReportes,
                },
                {
                    title: 'Transferencias',
                    href: ReporteTransferenciasController.index(),
                    icon: ArrowLeftRight,
                    visible:
                        veReportes &&
                        (permite('transferencias.verificar') ||
                            permite('cobros.ver')),
                },
                {
                    title: 'Morosidad',
                    href: ReporteMorosidadController.index(),
                    icon: TriangleAlert,
                    visible: veReportes,
                },
                {
                    title: 'Vecinos y saldos',
                    href: ReporteVecinosSaldosController.index(),
                    icon: Contact,
                    visible: veReportes && permite('padron.ver'),
                },
                {
                    title: 'Gastos por categoría y proveedor',
                    href: ReporteGastosController.index(),
                    icon: ChartPie,
                    visible: veReportes && permite('tesoreria.ver'),
                },
                {
                    title: 'Informe financiero',
                    href: InformeFinancieroController.index(),
                    icon: Landmark,
                    visible: veReportes,
                },
                {
                    // No exige reportes.ver: cada sección pide el permiso de su módulo
                    title: 'Inventario de stickers y carnets',
                    href: ReporteInventarioController.index(),
                    icon: Boxes,
                    visible: permite('vehiculos.ver') || permite('carnets.ver'),
                },
            ],
        },
        {
            title: 'Seguridad',
            icon: ShieldCheck,
            items: [
                {
                    title: 'Entrada de visitas',
                    href: VisitaController.create(),
                    icon: DoorOpen,
                    visible: registraVisitas,
                },
                {
                    title: 'Escanear QR',
                    href: EscaneoQrController.index(),
                    icon: QrCode,
                    visible: registraVisitas,
                },
                {
                    title: 'Medios de entrada',
                    href: MedioEntradaController.index(),
                    icon: SlidersHorizontal,
                    visible: configuraMedios,
                },
                {
                    title: 'Autorizaciones frecuentes',
                    href: AutorizadoFrecuenteController.create(),
                    icon: CalendarClock,
                    visible: registraFrecuentes,
                },
                {
                    title: 'Mi código QR',
                    href: PortalQrController.show(),
                    icon: QrCode,
                    visible: puedeUsarQr,
                },
                {
                    title: 'Guardias',
                    href: GuardiaController.index(),
                    icon: UserCheck,
                    visible: permite('guardias.ver'),
                },
                {
                    title: 'Turnos',
                    href: TurnoController.index(),
                    icon: CalendarDays,
                    visible: permite('turnos.ver'),
                },
                {
                    title: 'Mis turnos',
                    href: TurnoController.misTurnos(),
                    icon: CalendarClock,
                    visible:
                        auth.esGuardia && permite('entrega_turnos.registrar'),
                },
                {
                    title: 'Incidencias',
                    href: IncidenciaController.index(),
                    icon: TriangleAlert,
                    visible: permite('incidencias.ver'),
                },
                {
                    title: 'Bitácora de accesos',
                    href: BitacoraAccesosController.index(),
                    icon: ClipboardList,
                    visible: permite('bitacora.ver'),
                },
                {
                    title: 'Reportar incidencia',
                    href: IncidenciaController.misIncidencias(),
                    icon: TriangleAlert,
                    visible: auth.esGuardia && permite('incidencias.registrar'),
                },
                {
                    title: 'Vehículos',
                    href: VehiculoController.index(),
                    icon: Car,
                    visible: permite('vehiculos.ver'),
                },
                {
                    title: 'Carnets',
                    href: CarnetController.index(),
                    icon: IdCard,
                    visible: permite('carnets.ver'),
                },
            ],
        },
        {
            title: 'Administración',
            icon: Settings2,
            items: [
                {
                    title: 'Usuarios',
                    href: CuentaController.index(),
                    icon: Users,
                    visible: auth.puedeAdministrarUsuarios,
                },
                {
                    title: 'Auditoría',
                    href: AuditoriaController.index(),
                    icon: ScrollText,
                    visible: permite('auditoria.ver'),
                },
            ],
        },
    ];

    // Seguridad conserva el submenú cuando incluye el código QR del residente.
    const items = opciones.flatMap((opcion): (NavItem | NavGroup)[] => {
        if (!('items' in opcion)) {
            return opcion.visible ? [opcion] : [];
        }

        const visibles = opcion.items.filter((item) => item.visible);

        const conservaSubmenu =
            opcion.title === 'Seguridad' &&
            (registraVisitas ||
                configuraMedios ||
                registraFrecuentes ||
                puedeUsarQr);

        return visibles.length > 1 || conservaSubmenu
            ? [{ ...opcion, items: visibles }]
            : visibles;
    });

    return (
        <Sidebar collapsible="offcanvas">
            <SidebarHeader className="px-6 py-8">
                <Link href={dashboard()}>
                    <AppLogo />
                </Link>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={items} />
            </SidebarContent>

            <SidebarFooter className="border-t border-sidebar-border p-3">
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
