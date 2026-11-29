import { Form, Head, Link, usePage } from '@inertiajs/react';
import { FileSpreadsheet, FileText, Filter } from 'lucide-react';
import ReporteVecinosSaldosController from '@/actions/Patronato/Presentacion/Controllers/ReporteVecinosSaldosController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatoMonto } from '@/lib/formato';

type Filtros = {
    situacion: string | null;
    activa: boolean | null;
    tipo_vivienda: number | null;
    ocupacion: string | null;
    buscar: string | null;
};

type Opcion = { valor: string; texto: string };

type Resumen = {
    situaciones: {
        situacion: string;
        viviendas: number;
        saldo: string;
        por_verificar: string;
    }[];
    viviendas: number;
    por_cobrar: string;
    a_favor: string;
    neto: string;
    por_verificar: string;
};

type Vivienda = {
    vivienda_id: number;
    codigo: string;
    tipo: string | null;
    ocupacion_texto: string;
    activa: boolean;
    responsable: string | null;
    cargos: string;
    pagos_confirmados: string;
    ajustes: string;
    saldo: string;
    situacion_texto: string;
    por_verificar: string;
};

type Pagina = {
    data: Vivienda[];
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

const claseSelect =
    'h-10 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none';

const SIN_RESPONSABLE = 'Sin responsable de pago';

function Dato({ titulo, monto }: { titulo: string; monto: string }) {
    return (
        <div className="rounded-xl border p-4">
            <dt className="text-sm text-muted-foreground">{titulo}</dt>
            <dd className="text-2xl font-semibold">L {formatoMonto(monto)}</dd>
        </div>
    );
}

export default function ReporteVecinosSaldos({
    filtros,
    opciones,
    resumen,
    viviendas,
}: {
    filtros: Filtros;
    opciones: {
        situaciones: Opcion[];
        ocupaciones: Opcion[];
        tipos: { id: number; nombre: string; activo: boolean }[];
    };
    resumen: Resumen;
    viviendas: Pagina;
}) {
    const { errors } = usePage().props;

    // La exportación usa los mismos filtros que la pantalla
    const consulta = {
        situacion: filtros.situacion ?? undefined,
        activa: filtros.activa === null ? undefined : filtros.activa ? 1 : 0,
        tipo_vivienda: filtros.tipo_vivienda ?? undefined,
        ocupacion: filtros.ocupacion ?? undefined,
        buscar: filtros.buscar ?? undefined,
    };

    const textoSituacion = (situacion: string) =>
        opciones.situaciones.find((opcion) => opcion.valor === situacion)
            ?.texto ?? situacion;

    return (
        <>
            <Head title="Vecinos y saldos" />

            <div className="mx-auto w-full max-w-6xl space-y-6 p-4 md:p-10">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">
                        Vecinos y saldos
                    </h1>
                    <p className="mt-1 text-muted-foreground">
                        Saldo oficial = cargos − pagos confirmados + ajustes. Lo
                        pendiente de verificar no reduce el saldo.
                    </p>
                </div>

                <Form
                    {...ReporteVecinosSaldosController.index.form()}
                    options={{ preserveScroll: true }}
                    className="grid gap-4 rounded-xl border p-4 sm:grid-cols-2 lg:grid-cols-5"
                >
                    {({ errors: errores, processing }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="situacion">Situación</Label>
                                <select
                                    id="situacion"
                                    name="situacion"
                                    defaultValue={filtros.situacion ?? ''}
                                    className={claseSelect}
                                >
                                    <option value="">Todas</option>
                                    {opciones.situaciones.map((opcion) => (
                                        <option
                                            key={opcion.valor}
                                            value={opcion.valor}
                                        >
                                            {opcion.texto}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errores.situacion} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="activa">Viviendas</Label>
                                <select
                                    id="activa"
                                    name="activa"
                                    defaultValue={
                                        filtros.activa === null
                                            ? ''
                                            : filtros.activa
                                              ? '1'
                                              : '0'
                                    }
                                    className={claseSelect}
                                >
                                    <option value="">Todas</option>
                                    <option value="1">Solo activas</option>
                                    <option value="0">Solo inactivas</option>
                                </select>
                                <InputError message={errores.activa} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="tipo_vivienda">Tipo</Label>
                                <select
                                    id="tipo_vivienda"
                                    name="tipo_vivienda"
                                    defaultValue={filtros.tipo_vivienda ?? ''}
                                    className={claseSelect}
                                >
                                    <option value="">Todos</option>
                                    {opciones.tipos.map((tipo) => (
                                        <option key={tipo.id} value={tipo.id}>
                                            {tipo.nombre}
                                            {!tipo.activo && ' (inactivo)'}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errores.tipo_vivienda} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="ocupacion">Ocupación</Label>
                                <select
                                    id="ocupacion"
                                    name="ocupacion"
                                    defaultValue={filtros.ocupacion ?? ''}
                                    className={claseSelect}
                                >
                                    <option value="">Todas</option>
                                    {opciones.ocupaciones.map((opcion) => (
                                        <option
                                            key={opcion.valor}
                                            value={opcion.valor}
                                        >
                                            {opcion.texto}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errores.ocupacion} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="buscar">Buscar</Label>
                                <Input
                                    id="buscar"
                                    name="buscar"
                                    placeholder="Vivienda o responsable"
                                    defaultValue={filtros.buscar ?? ''}
                                />
                                <InputError message={errores.buscar} />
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
                            href={ReporteVecinosSaldosController.exportar.url(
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
                            href={ReporteVecinosSaldosController.exportar.url(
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
                <dl className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <Dato
                        titulo="Total por cobrar"
                        monto={resumen.por_cobrar}
                    />
                    <Dato titulo="Total a favor" monto={resumen.a_favor} />
                    <Dato titulo="Saldo neto" monto={resumen.neto} />
                    <Dato
                        titulo="Por verificar (no reduce el saldo)"
                        monto={resumen.por_verificar}
                    />
                </dl>

                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted text-left">
                            <tr>
                                <th className="p-3 font-medium">Situación</th>
                                <th className="p-3 text-right font-medium">
                                    Viviendas
                                </th>
                                <th className="p-3 text-right font-medium">
                                    Saldo
                                </th>
                                <th className="p-3 text-right font-medium">
                                    Por verificar
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {resumen.situaciones.map((fila) => (
                                <tr key={fila.situacion}>
                                    <td className="p-3">
                                        {textoSituacion(fila.situacion)}
                                    </td>
                                    <td className="p-3 text-right">
                                        {fila.viviendas}
                                    </td>
                                    <td className="p-3 text-right whitespace-nowrap">
                                        L {formatoMonto(fila.saldo)}
                                    </td>
                                    <td className="p-3 text-right whitespace-nowrap">
                                        L {formatoMonto(fila.por_verificar)}
                                    </td>
                                </tr>
                            ))}
                            <tr className="bg-muted/50 font-semibold">
                                <td className="p-3">Total</td>
                                <td className="p-3 text-right">
                                    {resumen.viviendas}
                                </td>
                                <td className="p-3 text-right whitespace-nowrap">
                                    L {formatoMonto(resumen.neto)}
                                </td>
                                <td className="p-3 text-right whitespace-nowrap">
                                    L {formatoMonto(resumen.por_verificar)}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted text-left">
                            <tr>
                                <th className="p-3 font-medium">Vivienda</th>
                                <th className="p-3 font-medium">Tipo</th>
                                <th className="p-3 font-medium">Ocupación</th>
                                <th className="p-3 font-medium">Activa</th>
                                <th className="p-3 font-medium">
                                    Responsable de pago
                                </th>
                                <th className="p-3 text-right font-medium">
                                    Cargos
                                </th>
                                <th className="p-3 text-right font-medium">
                                    Pagos confirmados
                                </th>
                                <th className="p-3 text-right font-medium">
                                    Ajustes
                                </th>
                                <th className="p-3 text-right font-medium">
                                    Saldo
                                </th>
                                <th className="p-3 font-medium">Situación</th>
                                <th className="p-3 text-right font-medium">
                                    Por verificar
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {viviendas.data.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={11}
                                        className="p-4 text-center text-muted-foreground"
                                    >
                                        No hay viviendas con estos filtros.
                                    </td>
                                </tr>
                            )}
                            {viviendas.data.map((fila) => (
                                <tr key={fila.vivienda_id}>
                                    <td className="p-3">{fila.codigo}</td>
                                    <td className="p-3">{fila.tipo ?? '—'}</td>
                                    <td className="p-3">
                                        {fila.ocupacion_texto}
                                    </td>
                                    <td className="p-3">
                                        {fila.activa ? 'Sí' : 'No'}
                                    </td>
                                    <td className="p-3">
                                        {fila.responsable ?? SIN_RESPONSABLE}
                                    </td>
                                    <td className="p-3 text-right whitespace-nowrap">
                                        L {formatoMonto(fila.cargos)}
                                    </td>
                                    <td className="p-3 text-right whitespace-nowrap">
                                        L {formatoMonto(fila.pagos_confirmados)}
                                    </td>
                                    <td className="p-3 text-right whitespace-nowrap">
                                        L {formatoMonto(fila.ajustes)}
                                    </td>
                                    <td className="p-3 text-right whitespace-nowrap">
                                        L {formatoMonto(fila.saldo)}
                                    </td>
                                    <td className="p-3">
                                        {fila.situacion_texto}
                                    </td>
                                    <td className="p-3 text-right whitespace-nowrap">
                                        L {formatoMonto(fila.por_verificar)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {(viviendas.prev_page_url || viviendas.next_page_url) && (
                    <nav className="flex justify-end gap-3">
                        {viviendas.prev_page_url && (
                            <Button variant="outline" asChild>
                                <Link
                                    href={viviendas.prev_page_url}
                                    preserveScroll
                                >
                                    Anterior
                                </Link>
                            </Button>
                        )}
                        {viviendas.next_page_url && (
                            <Button variant="outline" asChild>
                                <Link
                                    href={viviendas.next_page_url}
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
