import { Form, Head, Link, usePage } from '@inertiajs/react';
import { FileSpreadsheet, FileText, Filter } from 'lucide-react';
import ReporteInventarioController from '@/actions/Patronato/Presentacion/Controllers/ReporteInventarioController';
import EstadoCredencial from '@/components/credenciales/estado-credencial';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { EstadoCredencial as Estado } from '@/types/credenciales';
import { ESTADOS_CREDENCIAL } from '@/types/credenciales';

type Seccion = 'stickers' | 'carnets';

type Filtros = {
    estado: string | null;
    vivienda: number | null;
    desde: string | null;
    hasta: string | null;
    seccion: Seccion;
};

type Totales = {
    estados: { estado: Estado; cantidad: number }[];
    total: number;
};

type Sticker = {
    id: number;
    numero: string;
    estado: Estado;
    fecha_emision: string;
    motivo: string | null;
    vivienda: string;
    vehiculo_tipo_texto: string;
    marca: string | null;
    modelo: string | null;
    color: string | null;
    identificacion: string;
    vehiculo_activo: boolean;
};

type Carnet = {
    id: number;
    numero: string;
    estado: Estado;
    fecha_emision: string;
    vigente_hasta: string | null;
    vigencia_terminada: boolean;
    motivo: string | null;
    residente: string;
    viviendas: string[];
    residente_activo: boolean;
};

type Pagina<T> = {
    data: T[];
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

const claseSelect =
    'h-10 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none';

const TITULOS: Record<Seccion, string> = {
    stickers: 'Stickers',
    carnets: 'Carnets',
};

const siNo = (valor: boolean) => (valor ? 'Sí' : 'No');

function Resumen({ titulo, totales }: { titulo: string; totales: Totales }) {
    return (
        <div className="rounded-xl border p-4">
            <h2 className="font-semibold">
                {titulo} ({totales.total})
            </h2>
            <dl className="mt-2 grid grid-cols-2 gap-x-4 gap-y-1 text-sm sm:grid-cols-3">
                {totales.estados.map((fila) => (
                    <div
                        key={fila.estado}
                        className="flex justify-between gap-2"
                    >
                        <dt className="text-muted-foreground">
                            {ESTADOS_CREDENCIAL[fila.estado]}
                        </dt>
                        <dd className="font-medium">{fila.cantidad}</dd>
                    </div>
                ))}
            </dl>
        </div>
    );
}

function TablaStickers({ filas }: { filas: Sticker[] }) {
    return (
        <table className="w-full text-sm">
            <thead className="bg-muted text-left">
                <tr>
                    <th className="p-3 font-medium">Número</th>
                    <th className="p-3 font-medium">Estado</th>
                    <th className="p-3 font-medium">Emisión</th>
                    <th className="p-3 font-medium">Vivienda</th>
                    <th className="p-3 font-medium">Vehículo</th>
                    <th className="p-3 font-medium">Placa o comprobante</th>
                    <th className="p-3 font-medium">Vehículo activo</th>
                    <th className="p-3 font-medium">Motivo</th>
                </tr>
            </thead>
            <tbody className="divide-y">
                {filas.length === 0 && (
                    <tr>
                        <td
                            colSpan={8}
                            className="p-4 text-center text-muted-foreground"
                        >
                            No hay stickers con estos filtros.
                        </td>
                    </tr>
                )}
                {filas.map((fila) => (
                    <tr key={fila.id}>
                        <td className="p-3">{fila.numero}</td>
                        <td className="p-3">
                            <EstadoCredencial estado={fila.estado} />
                        </td>
                        <td className="p-3 whitespace-nowrap">
                            {fila.fecha_emision}
                        </td>
                        <td className="p-3">{fila.vivienda}</td>
                        <td className="p-3">
                            {[
                                fila.vehiculo_tipo_texto,
                                fila.marca,
                                fila.modelo,
                                fila.color,
                            ]
                                .filter(Boolean)
                                .join(' ')}
                        </td>
                        <td className="p-3">{fila.identificacion}</td>
                        <td className="p-3">{siNo(fila.vehiculo_activo)}</td>
                        <td className="p-3">{fila.motivo ?? '—'}</td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}

function TablaCarnets({ filas }: { filas: Carnet[] }) {
    return (
        <table className="w-full text-sm">
            <thead className="bg-muted text-left">
                <tr>
                    <th className="p-3 font-medium">Número</th>
                    <th className="p-3 font-medium">Estado</th>
                    <th className="p-3 font-medium">Emisión</th>
                    <th className="p-3 font-medium">Vigente hasta</th>
                    <th className="p-3 font-medium">Vigencia terminada</th>
                    <th className="p-3 font-medium">Residente</th>
                    <th className="p-3 font-medium">Viviendas</th>
                    <th className="p-3 font-medium">Residente activo</th>
                    <th className="p-3 font-medium">Motivo</th>
                </tr>
            </thead>
            <tbody className="divide-y">
                {filas.length === 0 && (
                    <tr>
                        <td
                            colSpan={9}
                            className="p-4 text-center text-muted-foreground"
                        >
                            No hay carnets con estos filtros.
                        </td>
                    </tr>
                )}
                {filas.map((fila) => (
                    <tr key={fila.id}>
                        <td className="p-3">{fila.numero}</td>
                        <td className="p-3">
                            <EstadoCredencial estado={fila.estado} />
                        </td>
                        <td className="p-3 whitespace-nowrap">
                            {fila.fecha_emision}
                        </td>
                        <td className="p-3 whitespace-nowrap">
                            {fila.vigente_hasta ?? '—'}
                        </td>
                        <td className="p-3">{siNo(fila.vigencia_terminada)}</td>
                        <td className="p-3">{fila.residente}</td>
                        <td className="p-3">
                            {fila.viviendas.length === 0
                                ? '—'
                                : fila.viviendas.join(', ')}
                        </td>
                        <td className="p-3">{siNo(fila.residente_activo)}</td>
                        <td className="p-3">{fila.motivo ?? '—'}</td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}

export default function ReporteInventario({
    filtros,
    secciones,
    opciones,
    totales,
    registros,
}: {
    filtros: Filtros;
    secciones: Seccion[];
    opciones: {
        estados: { valor: string; texto: string }[];
        viviendas: { id: number; codigo: string }[];
    };
    totales: Partial<Record<Seccion, Totales>>;
    registros: Pagina<Sticker> | Pagina<Carnet>;
}) {
    const { errors } = usePage().props;

    // La exportación y las pestañas usan los mismos filtros que la pantalla
    const consulta = {
        estado: filtros.estado ?? undefined,
        vivienda: filtros.vivienda ?? undefined,
        desde: filtros.desde ?? undefined,
        hasta: filtros.hasta ?? undefined,
    };

    return (
        <>
            <Head title="Inventario de stickers y carnets" />

            <div className="mx-auto w-full max-w-6xl space-y-6 p-4 md:p-10">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">
                        Inventario de stickers y carnets
                    </h1>
                    <p className="mt-1 text-muted-foreground">
                        Los estados son los guardados. «Vigencia terminada» es
                        informativa: el carnet cambia de estado con la tarea
                        diaria.
                    </p>
                </div>

                <Form
                    {...ReporteInventarioController.index.form()}
                    options={{ preserveScroll: true }}
                    className="grid gap-4 rounded-xl border p-4 sm:grid-cols-2 lg:grid-cols-4"
                >
                    {({ errors: errores, processing }) => (
                        <>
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
                            <div className="grid gap-2">
                                <Label htmlFor="desde">Emitidos desde</Label>
                                <Input
                                    id="desde"
                                    name="desde"
                                    type="date"
                                    defaultValue={filtros.desde ?? ''}
                                />
                                <InputError message={errores.desde} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="hasta">Emitidos hasta</Label>
                                <Input
                                    id="hasta"
                                    name="hasta"
                                    type="date"
                                    defaultValue={filtros.hasta ?? ''}
                                />
                                <InputError message={errores.hasta} />
                            </div>
                            <input
                                type="hidden"
                                name="seccion"
                                value={filtros.seccion}
                            />
                            <div className="flex items-end sm:col-span-2 lg:col-span-4">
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
                            href={ReporteInventarioController.exportar.url(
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
                            href={ReporteInventarioController.exportar.url(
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
                <div className="grid gap-3 md:grid-cols-2">
                    {secciones.map((seccion) => {
                        const total = totales[seccion];

                        return (
                            total && (
                                <Resumen
                                    key={seccion}
                                    titulo={TITULOS[seccion]}
                                    totales={total}
                                />
                            )
                        );
                    })}
                </div>

                <nav className="flex flex-wrap gap-2" aria-label="Secciones">
                    {secciones.map((seccion) => (
                        <Button
                            key={seccion}
                            asChild
                            variant={
                                filtros.seccion === seccion
                                    ? 'default'
                                    : 'outline'
                            }
                        >
                            <Link
                                href={ReporteInventarioController.index.url({
                                    query: { ...consulta, seccion },
                                })}
                                preserveScroll
                            >
                                {TITULOS[seccion]} (
                                {totales[seccion]?.total ?? 0})
                            </Link>
                        </Button>
                    ))}
                </nav>

                <div className="overflow-x-auto rounded-xl border">
                    {filtros.seccion === 'carnets' ? (
                        <TablaCarnets
                            filas={(registros as Pagina<Carnet>).data}
                        />
                    ) : (
                        <TablaStickers
                            filas={(registros as Pagina<Sticker>).data}
                        />
                    )}
                </div>

                {(registros.prev_page_url || registros.next_page_url) && (
                    <nav className="flex justify-end gap-3">
                        {registros.prev_page_url && (
                            <Button variant="outline" asChild>
                                <Link
                                    href={registros.prev_page_url}
                                    preserveScroll
                                >
                                    Anterior
                                </Link>
                            </Button>
                        )}
                        {registros.next_page_url && (
                            <Button variant="outline" asChild>
                                <Link
                                    href={registros.next_page_url}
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
