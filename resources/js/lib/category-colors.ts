type CategoryColor = { dot: string; segment: string };

const palette: Record<string, CategoryColor> = {
    Mercado: { dot: '#0E6B53', segment: '#2FA37F' },
    'Comida fuera': { dot: '#B45309', segment: '#e9a333' },
    Vehículo: { dot: '#2075bc', segment: '#3985ce' },
    Servicios: { dot: '#823b76', segment: '#943f83' },
    Salud: { dot: '#B42318', segment: '#ed6b5c' },
    Hogar: { dot: '#0F766E', segment: '#5EC4BA' },
    Ocio: { dot: '#9D174D', segment: '#E58AB1' },
    Educación: { dot: '#4D7C0F', segment: '#A3CF5C' },
    Otros: { dot: '#5F6B66', segment: '#A5B0AB' },
};

const fallback: CategoryColor = { dot: '#5F6B66', segment: '#A5B0AB' };

export function categoryColor(name: string): CategoryColor {
    return palette[name] ?? fallback;
}
