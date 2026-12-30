// One plain mark per power, so a power can be told apart without its color. Drawn in a 16 by 16 box.
export const emblems: Record<string, string> = {
    US: 'M3 4.2H13V6H3ZM3 7.1H13V8.9H3ZM3 10H13V11.8H3Z',
    SU: 'M8 3 13.2 12.4H2.8Z',
    JP: 'M8 3.6A4.4 4.4 0 1 0 8 12.4 4.4 4.4 0 1 0 8 3.6Z',
    IT: 'M3.4 3.4H5.6V12.6H3.4ZM6.9 3.4H9.1V12.6H6.9ZM10.4 3.4H12.6V12.6H10.4Z',
    DE: 'M3 8.2 8 3.6 13 8.2V11.4L8 6.8 3 11.4Z',
    GB: 'M6.7 3H9.3V6.7H13V9.3H9.3V13H6.7V9.3H3V6.7H6.7Z',
    FR: 'M8 2.6 12.4 8 8 13.4 3.6 8Z',
};
