import { Head, Link, router, usePage } from '@inertiajs/react';
import { FileSpreadsheet, FileText, ListChecks } from 'lucide-react';
import { useState } from 'react';
import IncidenciaController from '@/actions/Patronato/Presentacion/Controllers/IncidenciaController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import IncidenciaItem from '@/components/vigilancia/incidencia-item';
import TiposIncidenciaDialog from '@/components/vigilancia/tipos-incidencia-dialog';
import type { Incidencia, TipoIncidencia } from '@/types/vigilancia';

const claseSelect =
    'h-10 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none';

type Paginado<T> = {
    data: T[];
    prev_page_url: string | null;
    next_page_url: string | null;
};

type Filtros = {
    tipo: number | null;
    urgentes: boolean;
    desde: string | null;
    hasta: string | null;
    guardia: number | null;
};

// Incidencias que registraron los guardias, con filtros por tipo, urgencia, fechas y guardia
export default function Incidencias({
    tipo,
    urgentes,
    desde,
    hasta,
    guardia,
    incidencias,
    tipos,
    guardias,
}: Filtros & {
    incidencias: Paginado<Incidencia>;
    tipos: TipoIncidencia[];
    guardias: { id: number; nombre: string }[];
}) {
    const { auth, errors } = usePage().props;
    const puedeRegistrar = auth.permisos.includes('tipos_incidencia.registrar');
    const [catalogo, setCatalogo] = useState(false);

    // Solo se envían los filtros con valor; sin fechas se ven todas las incidencias
    const consultaDe = (filtros: Filtros) => ({
        ...(filtros.tipo ? { tipo: filtros.tipo } : {}),
        ...(filtros.urgentes ? { urgentes: 1 } : {}),
        ...(filtros.desde ? { desde: filtros.desde } : {}),
        ...(filtros.hasta ? { hasta: filtros.hasta } : {}),
        ...(filtros.guardia ? { guardia: filtros.guardia } : {}),
    });

    const actuales: Filtros = { tipo, urgentes, desde, hasta, guardia };
    const consulta = consultaDe(actuales);

    const filtrar = (cambios: Partial<Filtros>) => {
        router.get(
            IncidenciaController.index.url(),
            consultaDe({ ...actuales, ...cambios }),
            { preserveState: true, preserveScroll: true },
        );
    };

    return (
        <>
            <Head title="Incidencias" />

            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-10">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <h1 className="text-3xl font-bold tracking-tight">
                        Incidencias
                    </h1>
                    {puedeRegistrar && (
                        <Button
                            variant="outline"
                            onClick={() => setCatalogo(true)}
                        >
                            <ListChecks />
                            Tipos de incidencia
                        </Button>
                    )}
                </div>

                <div className="flex flex-wrap items-center gap-4">
                    <select
                        aria-label="Filtrar por tipo"
                        value={tipo ?? ''}
                        onChange={(evento) =>
                            filtrar({
                                tipo: Number(evento.target.value) || null,
                            })
                        }
                        className={claseSelect}
                    >
                        <option value="">Todos los tipos</option>
                        {tipos.map((opcion) => (
                            <option key={opcion.id} value={opcion.id}>
                                {opcion.nombre}
                            </option>
                        ))}
                    </select>
                    <select
                        aria-label="Filtrar por guardia"
                        value={guardia ?? ''}
                        onChange={(evento) =>
                            filtrar({
                                guardia: Number(evento.target.value) || null,
                            })
                        }
                        className={claseSelect}
                    >
                        <option value="">Todos los guardias</option>
                        {guardias.map((opcion) => (
                            <option key={opcion.id} value={opcion.id}>
                                {opcion.nombre}
                            </option>
                        ))}
                    </select>
                    <label className="flex items-center gap-2 text-sm">
                        Desde
                        <input
                            type="date"
                            aria-label="Desde"
                            value={desde ?? ''}
                            onChange={(evento) =>
                                filtrar({ desde: evento.target.value || null })
                            }
                            className={claseSelect}
                        />
                    </label>
                    <label className="flex items-center gap-2 text-sm">
                        Hasta
                        <input
                            type="date"
                            aria-label="Hasta"
                            value={hasta ?? ''}
                            onChange={(evento) =>
                                filtrar({ hasta: evento.target.value || null })
                            }
                            className={claseSelect}
                        />
                    </label>
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={urgentes}
                            onChange={(evento) =>
                                filtrar({ urgentes: evento.target.checked })
                            }
                            className="size-4"
                        />
                        Solo urgentes
                    </label>
                </div>
                <InputError message={errors.tipo} />
                <InputError message={errors.guardia} />
                <InputError message={errors.desde} />
                <InputError message={errors.hasta} />

                <div className="flex flex-wrap gap-2">
                    <Button asChild variant="outline">
                        <a
                            href={IncidenciaController.exportar.url(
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
                            href={IncidenciaController.exportar.url(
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

                {incidencias.data.length === 0 ? (
                    <p className="text-muted-foreground">
                        No hay incidencias registradas.
                    </p>
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {incidencias.data.map((incidencia) => (
                            <IncidenciaItem
                                key={incidencia.id}
                                incidencia={incidencia}
                            />
                        ))}
                    </ul>
                )}

                {(incidencias.prev_page_url || incidencias.next_page_url) && (
                    <nav className="flex justify-end gap-3">
                        {incidencias.prev_page_url && (
                            <Button variant="outline" asChild>
                                <Link href={incidencias.prev_page_url}>
                                    Anterior
                                </Link>
                            </Button>
                        )}
                        {incidencias.next_page_url && (
                            <Button variant="outline" asChild>
                                <Link href={incidencias.next_page_url}>
                                    Siguiente
                                </Link>
                            </Button>
                        )}
                    </nav>
                )}
            </div>

            {catalogo && (
                <TiposIncidenciaDialog
                    tipos={tipos}
                    onClose={() => setCatalogo(false)}
                />
            )}
        </>
    );
}
