type CategoryColor = { dot: string; segment: string };

const palette: Record<string, CategoryColor> = {
    Mercado: { dot: '#0E6B53', segment: '#2FA37F' },
    'Comida fuera': { dot: '#B45309', segment: '#F0A35E' },
    Vehículo: { dot: '#6B4FA0', segment: '#A58BD4' },
    Servicios: { dot: '#2F5FA7', segment: '#6E97D6' },
    Salud: { dot: '#B42318', segment: '#EE8B83' },
    Hogar: { dot: '#0F766E', segment: '#5EC4BA' },
    Ocio: { dot: '#9D174D', segment: '#E58AB1' },
    Educación: { dot: '#4D7C0F', segment: '#A3CF5C' },
    Otros: { dot: '#5F6B66', segment: '#A5B0AB' },
};

const fallback: CategoryColor = { dot: '#5F6B66', segment: '#A5B0AB' };

export function categoryColor(name: string): CategoryColor {
    return palette[name] ?? fallback;
}
