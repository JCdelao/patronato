import { Form, Head, Link, usePage } from '@inertiajs/react';
import { FileSpreadsheet, FileText, Filter } from 'lucide-react';
import ReporteGastosController from '@/actions/Patronato/Presentacion/Controllers/ReporteGastosController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatoMonto } from '@/lib/formato';

type Pestana = 'vigentes' | 'anulados';

type Filtros = {
    desde: string;
    hasta: string;
    categoria: number | null;
    proveedor: string | null;
    sin_proveedor: boolean;
    seccion: Pestana;
};

type Grupo = { gastos: number; monto: string };

type Categoria = Grupo & {
    categoria: string;
    proveedores: (Grupo & { proveedor: string | null })[];
};

type Seccion = Grupo & { categorias: Categoria[] };

type Resumen = {
    con_proveedor: Seccion;
    sin_proveedor: Seccion;
    anulados: Seccion;
};

type Gasto = {
    id: number;
    fecha: string;
    categoria: string;
    proveedor: string | null;
    concepto: string;
    numero_comprobante: string;
    forma_pago_texto: string | null;
    monto: string;
    estado_texto: string;
    factura: boolean;
    registrado_por: string | null;
    motivo_anulacion: string | null;
};

type Pagina = {
    data: Gasto[];
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

const claseSelect =
    'h-10 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none';

const PESTANAS: { valor: Pestana; titulo: string }[] = [
    { valor: 'vigentes', titulo: 'Vigentes' },
    { valor: 'anulados', titulo: 'Anulados' },
];

const SECCIONES: {
    clave: keyof Resumen;
    titulo: string;
    porProveedor: boolean;
}[] = [
    {
        clave: 'con_proveedor',
        titulo: 'Por categoría y proveedor',
        porProveedor: true,
    },
    { clave: 'sin_proveedor', titulo: 'Sin proveedor', porProveedor: false },
    { clave: 'anulados', titulo: 'Anulados (no suman)', porProveedor: true },
];

const SIN_PROVEEDOR = 'Sin proveedor';

// El navegador junta los espacios de una opción; las comillas muestran los de los extremos
function textoOpcion(texto: string) {
    return texto.trim() === texto ? texto : `"${texto}"`;
}

function Dato({ titulo, grupo }: { titulo: string; grupo: Grupo }) {
    return (
        <div className="rounded-xl border p-4">
            <dt className="text-sm text-muted-foreground">
                {titulo} ({grupo.gastos})
            </dt>
            <dd className="text-2xl font-semibold">
                L {formatoMonto(grupo.monto)}
            </dd>
        </div>
    );
}

function TablaSeccion({
    titulo,
    seccion,
    porProveedor,
}: {
    titulo: string;
    seccion: Seccion;
    porProveedor: boolean;
}) {
    const columnas = porProveedor ? 4 : 3;

    return (
        <section className="space-y-2">
            <h2 className="text-lg font-semibold">{titulo}</h2>
            <div className="overflow-x-auto rounded-xl border">
                <table className="w-full text-sm">
                    <thead className="bg-muted text-left">
                        <tr>
                            <th className="p-3 font-medium">Categoría</th>
                            {porProveedor && (
                                <th className="p-3 font-medium">Proveedor</th>
                            )}
                            <th className="p-3 text-right font-medium">
                                Gastos
                            </th>
                            <th className="p-3 text-right font-medium">
                                Monto
                            </th>
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {seccion.categorias.length === 0 && (
                            <tr>
                                <td
                                    colSpan={columnas}
                                    className="p-4 text-center text-muted-foreground"
                                >
                                    No hay gastos en esta sección con estos
                                    filtros.
                                </td>
                            </tr>
                        )}
                        {seccion.categorias.map((categoria) =>
                            porProveedor ? (
                                [
                                    ...categoria.proveedores.map(
                                        (proveedor, indice) => (
                                            <tr
                                                key={`${categoria.categoria}-${indice}`}
                                            >
                                                <td className="p-3">
                                                    {categoria.categoria}
                                                </td>
                                                <td className="p-3 whitespace-pre-wrap">
                                                    {proveedor.proveedor ??
                                                        SIN_PROVEEDOR}
                                                </td>
                                                <td className="p-3 text-right">
                                                    {proveedor.gastos}
                                                </td>
                                                <td className="p-3 text-right whitespace-nowrap">
                                                    L{' '}
                                                    {formatoMonto(
                                                        proveedor.monto,
                                                    )}
                                                </td>
                                            </tr>
                                        ),
                                    ),
                                    <tr
                                        key={`${categoria.categoria}-subtotal`}
                                        className="font-semibold"
                                    >
                                        <td className="p-3" colSpan={2}>
                                            Subtotal de {categoria.categoria}
                                        </td>
                                        <td className="p-3 text-right">
                                            {categoria.gastos}
                                        </td>
                                        <td className="p-3 text-right whitespace-nowrap">
                                            L {formatoMonto(categoria.monto)}
                                        </td>
                                    </tr>,
                                ]
                            ) : (
                                <tr key={categoria.categoria}>
                                    <td className="p-3">
                                        {categoria.categoria}
                                    </td>
                                    <td className="p-3 text-right">
                                        {categoria.gastos}
                                    </td>
                                    <td className="p-3 text-right whitespace-nowrap">
                                        L {formatoMonto(categoria.monto)}
                                    </td>
                                </tr>
                            ),
                        )}
                        <tr className="bg-muted/50 font-semibold">
                            <td className="p-3" colSpan={porProveedor ? 2 : 1}>
                                Total de la sección
                            </td>
                            <td className="p-3 text-right">{seccion.gastos}</td>
                            <td className="p-3 text-right whitespace-nowrap">
                                L {formatoMonto(seccion.monto)}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    );
}

export default function ReporteGastos({
    filtros,
    opciones,
    resumen,
    totales,
    gastos,
}: {
    filtros: Filtros;
    opciones: {
        categorias: { id: number; nombre: string; activa: boolean }[];
        proveedores: { clave: string; texto: string }[];
    };
    resumen: Resumen;
    totales: { vigentes: Grupo; anulados: Grupo };
    gastos: Pagina;
}) {
    const { errors } = usePage().props;

    // La exportación y las pestañas usan los mismos filtros que la pantalla
    const consulta = {
        desde: filtros.desde,
        hasta: filtros.hasta,
        categoria: filtros.categoria ?? undefined,
        proveedor: filtros.proveedor ?? undefined,
        sin_proveedor: filtros.sin_proveedor ? 1 : undefined,
    };

    return (
        <>
            <Head title="Gastos por categoría y proveedor" />

            <div className="mx-auto w-full max-w-6xl space-y-6 p-4 md:p-10">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">
                        Gastos por categoría y proveedor
                    </h1>
                    <p className="mt-1 text-muted-foreground">
                        Egresos vigentes por la fecha del gasto; los anulados
                        van aparte y no suman.
                    </p>
                </div>

                <Form
                    {...ReporteGastosController.index.form()}
                    options={{ preserveScroll: true }}
                    className="grid gap-4 rounded-xl border p-4 sm:grid-cols-2 lg:grid-cols-4"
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
                                <Label htmlFor="categoria">Categoría</Label>
                                <select
                                    id="categoria"
                                    name="categoria"
                                    defaultValue={filtros.categoria ?? ''}
                                    className={claseSelect}
                                >
                                    <option value="">Todas</option>
                                    {opciones.categorias.map((opcion) => (
                                        <option
                                            key={opcion.id}
                                            value={opcion.id}
                                        >
                                            {opcion.nombre}
                                            {!opcion.activa && ' (inactiva)'}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errores.categoria} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="proveedor">Proveedor</Label>
                                <select
                                    id="proveedor"
                                    name="proveedor"
                                    defaultValue={filtros.proveedor ?? ''}
                                    className={claseSelect}
                                >
                                    <option value="">Todos</option>
                                    {opciones.proveedores.map((opcion) => (
                                        <option
                                            key={opcion.clave}
                                            value={opcion.clave}
                                        >
                                            {textoOpcion(opcion.texto)}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errores.proveedor} />
                            </div>
                            <div className="flex flex-wrap items-end gap-4 sm:col-span-2 lg:col-span-4">
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        name="sin_proveedor"
                                        value="1"
                                        defaultChecked={filtros.sin_proveedor}
                                    />
                                    Solo gastos sin proveedor
                                </label>
                                <InputError message={errores.sin_proveedor} />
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
                            href={ReporteGastosController.exportar.url(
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
                            href={ReporteGastosController.exportar.url(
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
                <dl className="grid gap-3 sm:grid-cols-2">
                    <Dato titulo="Total vigente" grupo={totales.vigentes} />
                    <Dato titulo="Anulado (no suma)" grupo={totales.anulados} />
                </dl>

                {SECCIONES.map((seccion) => (
                    <TablaSeccion
                        key={seccion.clave}
                        titulo={seccion.titulo}
                        seccion={resumen[seccion.clave]}
                        porProveedor={seccion.porProveedor}
                    />
                ))}

                <h2 className="text-lg font-semibold">Detalle</h2>
                <nav className="flex flex-wrap gap-2" aria-label="Pestañas">
                    {PESTANAS.map((pestana) => (
                        <Button
                            key={pestana.valor}
                            asChild
                            variant={
                                filtros.seccion === pestana.valor
                                    ? 'default'
                                    : 'outline'
                            }
                        >
                            <Link
                                href={ReporteGastosController.index.url({
                                    query: {
                                        ...consulta,
                                        seccion: pestana.valor,
                                    },
                                })}
                                preserveScroll
                            >
                                {pestana.titulo} (
                                {pestana.valor === 'vigentes'
                                    ? totales.vigentes.gastos
                                    : totales.anulados.gastos}
                                )
                            </Link>
                        </Button>
                    ))}
                </nav>

                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted text-left">
                            <tr>
                                <th className="p-3 font-medium">Fecha</th>
                                <th className="p-3 font-medium">Categoría</th>
                                <th className="p-3 font-medium">Proveedor</th>
                                <th className="p-3 font-medium">Concepto</th>
                                <th className="p-3 font-medium">
                                    N.º comprobante
                                </th>
                                <th className="p-3 font-medium">
                                    Forma de pago
                                </th>
                                <th className="p-3 text-right font-medium">
                                    Monto
                                </th>
                                <th className="p-3 font-medium">Estado</th>
                                <th className="p-3 font-medium">Factura</th>
                                <th className="p-3 font-medium">
                                    Registrado por
                                </th>
                                <th className="p-3 font-medium">
                                    Motivo de anulación
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {gastos.data.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={11}
                                        className="p-4 text-center text-muted-foreground"
                                    >
                                        No hay gastos en esta pestaña con estos
                                        filtros.
                                    </td>
                                </tr>
                            )}
                            {gastos.data.map((fila) => (
                                <tr key={fila.id}>
                                    <td className="p-3 whitespace-nowrap">
                                        {fila.fecha}
                                    </td>
                                    <td className="p-3">{fila.categoria}</td>
                                    <td className="p-3 whitespace-pre-wrap">
                                        {fila.proveedor ?? SIN_PROVEEDOR}
                                    </td>
                                    <td className="p-3">{fila.concepto}</td>
                                    <td className="p-3">
                                        {fila.numero_comprobante}
                                    </td>
                                    <td className="p-3">
                                        {fila.forma_pago_texto ?? '—'}
                                    </td>
                                    <td className="p-3 text-right whitespace-nowrap">
                                        L {formatoMonto(fila.monto)}
                                    </td>
                                    <td className="p-3">{fila.estado_texto}</td>
                                    <td className="p-3">
                                        {fila.factura ? 'Sí' : 'No'}
                                    </td>
                                    <td className="p-3">
                                        {fila.registrado_por ?? '—'}
                                    </td>
                                    <td className="p-3">
                                        {fila.motivo_anulacion ?? '—'}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {(gastos.prev_page_url || gastos.next_page_url) && (
                    <nav className="flex justify-end gap-3">
                        {gastos.prev_page_url && (
                            <Button variant="outline" asChild>
                                <Link
                                    href={gastos.prev_page_url}
                                    preserveScroll
                                >
                                    Anterior
                                </Link>
                            </Button>
                        )}
                        {gastos.next_page_url && (
                            <Button variant="outline" asChild>
                                <Link
                                    href={gastos.next_page_url}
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
