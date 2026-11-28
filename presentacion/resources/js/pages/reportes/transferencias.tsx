import { Form, Head, Link, usePage } from '@inertiajs/react';
import { FileSpreadsheet, FileText, Filter } from 'lucide-react';
import ReporteTransferenciasController from '@/actions/Patronato/Presentacion/Controllers/ReporteTransferenciasController';
import EstadoPago from '@/components/finanzas/estado-pago';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatoMonto } from '@/lib/formato';

type Seccion = 'vigentes' | 'sin_efecto';

type Filtros = {
    desde: string;
    hasta: string;
    estado: string | null;
    origen: string | null;
    vivienda: number | null;
    seccion: Seccion;
};

type Opcion = { valor: string; texto: string };

type Grupo = { pagos: number; monto: string };

type Totales = {
    estados: (Grupo & { estado: string })[];
    pendientes: Grupo;
    confirmadas: Grupo;
    vigentes: Grupo;
    sin_efecto: Grupo;
};

type Transferencia = {
    id: number;
    fecha_pago: string;
    vivienda: string;
    monto: string;
    banco: string | null;
    numero_referencia: string | null;
    origen_texto: string;
    estado: string;
    registrado_por: string | null;
    verificado_por: string | null;
    verificado_en: string | null;
    motivo: string | null;
};

type Pagina = {
    data: Transferencia[];
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

const claseSelect =
    'h-10 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none';

const SECCIONES: { valor: Seccion; titulo: string }[] = [
    { valor: 'vigentes', titulo: 'Pendientes y confirmadas' },
    { valor: 'sin_efecto', titulo: 'Rechazadas y anuladas' },
];

function Dato({ titulo, grupo }: { titulo: string; grupo: Grupo }) {
    return (
        <div className="rounded-xl border p-4">
            <dt className="text-sm text-muted-foreground">
                {titulo} ({grupo.pagos})
            </dt>
            <dd className="text-2xl font-semibold">
                L {formatoMonto(grupo.monto)}
            </dd>
        </div>
    );
}

export default function ReporteTransferencias({
    filtros,
    opciones,
    totales,
    transferencias,
}: {
    filtros: Filtros;
    opciones: {
        estados: Opcion[];
        origenes: Opcion[];
        viviendas: { id: number; codigo: string }[];
    };
    totales: Totales;
    transferencias: Pagina;
}) {
    const { errors } = usePage().props;

    // La exportación y las pestañas usan los mismos filtros que la pantalla
    const consulta = {
        desde: filtros.desde,
        hasta: filtros.hasta,
        estado: filtros.estado ?? undefined,
        origen: filtros.origen ?? undefined,
        vivienda: filtros.vivienda ?? undefined,
    };

    return (
        <>
            <Head title="Transferencias" />

            <div className="mx-auto w-full max-w-6xl space-y-6 p-4 md:p-10">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">
                        Transferencias
                    </h1>
                    <p className="mt-1 text-muted-foreground">
                        Pendientes y confirmadas por fecha de pago, para
                        conciliar con el banco.
                    </p>
                </div>

                <Form
                    {...ReporteTransferenciasController.index.form()}
                    options={{ preserveScroll: true }}
                    className="grid gap-4 rounded-xl border p-4 sm:grid-cols-2 lg:grid-cols-5"
                >
                    {({ errors: errores, processing }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="desde">Desde</Label>
                                <Input
                                    id="desde"
                                    name="desde"
                                    type="date"
                                    defaultValue={filtros.desde}
                                />
                                <InputError message={errores.desde} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="hasta">Hasta</Label>
                                <Input
                                    id="hasta"
                                    name="hasta"
                                    type="date"
                                    defaultValue={filtros.hasta}
                                />
                                <InputError message={errores.hasta} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="estado">Estado</Label>
                                <select
                                    id="estado"
                                    name="estado"
                                    defaultValue={filtros.estado ?? ''}
                                    className={claseSelect}
                                >
                                    <option value="">Todos</option>
                                    {opciones.estados.map((opcion) => (
                                        <option
                                            key={opcion.valor}
                                            value={opcion.valor}
                                        >
                                            {opcion.texto}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errores.estado} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="origen">Origen</Label>
                                <select
                                    id="origen"
                                    name="origen"
                                    defaultValue={filtros.origen ?? ''}
                                    className={claseSelect}
                                >
                                    <option value="">Todos</option>
                                    {opciones.origenes.map((opcion) => (
                                        <option
                                            key={opcion.valor}
                                            value={opcion.valor}
                                        >
                                            {opcion.texto}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errores.origen} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="vivienda">Vivienda</Label>
                                <select
                                    id="vivienda"
                                    name="vivienda"
                                    defaultValue={filtros.vivienda ?? ''}
                                    className={claseSelect}
                                >
                                    <option value="">Todas</option>
                                    {opciones.viviendas.map((opcion) => (
                                        <option
                                            key={opcion.id}
                                            value={opcion.id}
                                        >
                                            {opcion.codigo}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errores.vivienda} />
                            </div>
                            <div className="flex items-end sm:col-span-2 lg:col-span-5">
                                <Button disabled={processing}>
                                    <Filter />
                                    Filtrar
                                </Button>
                            </div>
                        </>
                    )}
                </Form>

                <div className="flex flex-wrap gap-2">
                    <Button asChild variant="outline">
                        <a
                            href={ReporteTransferenciasController.exportar.url(
                                { formato: 'pdf' },
                                { query: consulta },
                            )}
                        >
                            <FileText />
                            Exportar PDF
                        </a>
                    </Button>
                    <Button asChild variant="outline">
                        <a
                            href={ReporteTransferenciasController.exportar.url(
                                { formato: 'excel' },
                                { query: consulta },
                            )}
                        >
                            <FileSpreadsheet />
                            Exportar Excel
                        </a>
                    </Button>
                </div>
                <InputError message={errors.exportar} />

                {/* Totales de todos los resultados filtrados, no solo de la página */}
                <dl className="grid gap-3 sm:grid-cols-3">
                    <Dato
                        titulo="Pendiente de verificar"
                        grupo={totales.pendientes}
                    />
                    <Dato titulo="Confirmado" grupo={totales.confirmadas} />
                    <Dato
                        titulo="Sin efecto (no suma)"
                        grupo={totales.sin_efecto}
                    />
                </dl>

                <nav className="flex flex-wrap gap-2" aria-label="Secciones">
                    {SECCIONES.map((seccion) => (
                        <Button
                            key={seccion.valor}
                            asChild
                            variant={
                                filtros.seccion === seccion.valor
                                    ? 'default'
                                    : 'outline'
                            }
                        >
                            <Link
                                href={ReporteTransferenciasController.index.url(
                                    {
                                        query: {
                                            ...consulta,
                                            seccion: seccion.valor,
                                        },
                                    },
                                )}
                                preserveScroll
                            >
                                {seccion.titulo} (
                                {seccion.valor === 'vigentes'
                                    ? totales.vigentes.pagos
                                    : totales.sin_efecto.pagos}
                                )
                            </Link>
                        </Button>
                    ))}
                </nav>

                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted text-left">
                            <tr>
                                <th className="p-3 font-medium">
                                    Fecha de pago
                                </th>
                                <th className="p-3 font-medium">Vivienda</th>
                                <th className="p-3 text-right font-medium">
                                    Monto
                                </th>
                                <th className="p-3 font-medium">
                                    Banco y referencia
                                </th>
                                <th className="p-3 font-medium">Origen</th>
                                <th className="p-3 font-medium">Estado</th>
                                <th className="p-3 font-medium">
                                    Registrada por
                                </th>
                                <th className="p-3 font-medium">
                                    Verificación
                                </th>
                                <th className="p-3 font-medium">Motivo</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {transferencias.data.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={9}
                                        className="p-4 text-center text-muted-foreground"
                                    >
                                        No hay transferencias en esta sección
                                        con estos filtros.
                                    </td>
                                </tr>
                            )}
                            {transferencias.data.map((fila) => (
                                <tr key={fila.id}>
                                    <td className="p-3 whitespace-nowrap">
                                        {fila.fecha_pago}
                                    </td>
                                    <td className="p-3">{fila.vivienda}</td>
                                    <td className="p-3 text-right whitespace-nowrap">
                                        L {formatoMonto(fila.monto)}
                                    </td>
                                    <td className="p-3">
                                        {fila.banco ?? '—'}
                                        <div className="text-muted-foreground">
                                            {fila.numero_referencia ?? '—'}
                                        </div>
                                    </td>
                                    <td className="p-3">{fila.origen_texto}</td>
                                    <td className="p-3">
                                        <EstadoPago estado={fila.estado} />
                                    </td>
                                    <td className="p-3">
                                        {fila.registrado_por ?? '—'}
                                    </td>
                                    <td className="p-3">
                                        {fila.verificado_por ?? '—'}
                                        {fila.verificado_en && (
                                            <div className="text-muted-foreground">
                                                {fila.verificado_en}
                                            </div>
                                        )}
                                    </td>
                                    <td className="p-3">
                                        {fila.motivo ?? '—'}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {(transferencias.prev_page_url ||
                    transferencias.next_page_url) && (
                    <nav className="flex justify-end gap-3">
                        {transferencias.prev_page_url && (
                            <Button variant="outline" asChild>
                                <Link
                                    href={transferencias.prev_page_url}
                                    preserveScroll
                                >
                                    Anterior
                                </Link>
                            </Button>
                        )}
                        {transferencias.next_page_url && (
                            <Button variant="outline" asChild>
                                <Link
                                    href={transferencias.next_page_url}
                                    preserveScroll
                                >
                                    Siguiente
                                </Link>
                            </Button>
                        )}
                    </nav>
                )}
            </div>
        </>
    );
}
