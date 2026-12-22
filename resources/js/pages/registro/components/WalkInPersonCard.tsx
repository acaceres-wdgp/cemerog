import React from 'react';
import Panel from '@/components/cemerog/Panel';

type Patch = { walk_in_name?: string; walk_in_age?: string; sex?: string };

const label = 'mb-1 block text-[13px] font-medium text-text-body';
const input =
    'h-9 w-full rounded-lg border border-input-border bg-white px-3 text-sm outline-none focus:border-primary';

/**
 * Someone from outside only for analyses or imaging: no registration, just
 * the name, the age and the sex (for the reference ranges of the results).
 */
export default function WalkInPersonCard({
    name,
    age,
    sex,
    errors,
    onChange,
}: {
    name: string;
    age: string;
    sex: string;
    errors: Partial<Record<string, string>>;
    onChange: (patch: Patch) => void;
}) {
    const error = (message?: string) =>
        message && <p className="mt-1 text-[12px] text-error">{message}</p>;

    return (
        <Panel
            title="Persona sin registro"
            description="Solo para esta orden: no se guarda en Pacientes."
        >
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-[1fr_110px]">
                <div>
                    <label htmlFor="walk_in_name" className={label}>
                        Nombre <span className="text-error">*</span>
                    </label>
                    <input
                        id="walk_in_name"
                        value={name}
                        maxLength={100}
                        placeholder="Nombre y apellido"
                        onChange={(e) =>
                            onChange({ walk_in_name: e.target.value })
                        }
                        className={input}
                    />
                    {error(errors.walk_in_name)}
                </div>
                <div>
                    <label htmlFor="walk_in_age" className={label}>
                        Edad <span className="text-error">*</span>
                    </label>
                    <input
                        id="walk_in_age"
                        type="number"
                        min={0}
                        max={120}
                        value={age}
                        placeholder="Años"
                        onChange={(e) =>
                            onChange({ walk_in_age: e.target.value })
                        }
                        className={input}
                    />
                    {error(errors.walk_in_age)}
                </div>
                <div className="sm:col-span-2">
                    <span className={label}>
                        Sexo <span className="text-error">*</span>
                    </span>
                    <div className="flex gap-4 pt-1">
                        {(['M', 'F'] as const).map((s) => (
                            <label
                                key={s}
                                className="flex cursor-pointer items-center gap-2 text-sm"
                            >
                                <input
                                    type="radio"
                                    name="walk_in_sex"
                                    value={s}
                                    checked={sex === s}
                                    onChange={() => onChange({ sex: s })}
                                    className="accent-primary"
                                />
                                {s === 'M' ? 'Masculino' : 'Femenino'}
                            </label>
                        ))}
                    </div>
                    {error(errors.sex)}
                </div>
            </div>
        </Panel>
    );
}
