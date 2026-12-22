import React from 'react';
import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import WalkInPersonCard from '@/pages/registro/components/WalkInPersonCard';

describe('Persona sin registro', () => {
    it('asks only for name, age and sex', () => {
        const onChange = vi.fn();
        render(
            <WalkInPersonCard
                name=""
                age=""
                sex=""
                errors={{}}
                onChange={onChange}
            />,
        );

        expect(screen.getAllByRole('textbox')).toHaveLength(1);
        fireEvent.change(screen.getByLabelText(/Nombre/), {
            target: { value: 'María Rosario' },
        });
        expect(onChange).toHaveBeenCalledWith({
            walk_in_name: 'María Rosario',
        });
        fireEvent.change(screen.getByLabelText(/Edad/), {
            target: { value: '34' },
        });
        expect(onChange).toHaveBeenCalledWith({ walk_in_age: '34' });
        fireEvent.click(screen.getByLabelText('Femenino'));
        expect(onChange).toHaveBeenCalledWith({ sex: 'F' });
    });

    it('shows the errors', () => {
        render(
            <WalkInPersonCard
                name=""
                age=""
                sex=""
                errors={{
                    walk_in_name: 'Escribe el nombre.',
                    walk_in_age: 'Escribe la edad.',
                    sex: 'Elige el sexo.',
                }}
                onChange={vi.fn()}
            />,
        );
        expect(screen.getByText('Escribe el nombre.')).toBeTruthy();
        expect(screen.getByText('Escribe la edad.')).toBeTruthy();
        expect(screen.getByText('Elige el sexo.')).toBeTruthy();
    });
});
