// The end of a game as one picture, to send to the others.
import { emblems } from './emblems.ts';

const PARTS = ['fill', 'stroke', 'stroke-width', 'stroke-dasharray', 'stroke-linejoin', 'stroke-linecap', 'stroke-opacity', 'opacity', 'font', 'text-anchor'];
const [WIDE, HEAD, FOOT] = [1600, 244, 182];

/** A copy that looks the same without the page's stylesheet. */
async function drawn(map: SVGSVGElement): Promise<HTMLImageElement> {
    const copy = map.cloneNode(true) as SVGSVGElement;
    const [from, to] = [map.querySelectorAll<SVGElement>('*'), copy.querySelectorAll<SVGElement>('*')];
    from.forEach((el, i) => {
        const look = getComputedStyle(el);
        for (const part of PARTS) to[i].style.setProperty(part, look.getPropertyValue(part));
    });
    copy.querySelectorAll('.name').forEach((name) => name.remove());
    // A phone shows the picture small, and without names there is room.
    copy.querySelectorAll('.stand > g').forEach((piece) => piece.setAttribute('transform', 'scale(1.35)'));
    const box = map.viewBox.baseVal;
    copy.removeAttribute('style');
    copy.setAttribute('width', `${box.width}`);
    copy.setAttribute('height', `${box.height}`);
    const image = new Image();
    image.src = `data:image/svg+xml;charset=utf-8,${encodeURIComponent(new XMLSerializer().serializeToString(copy))}`;
    await image.decode();
    return image;
}

export interface Ending { title: string; note: string; victors: string[]; standings: { power: string; name: string; player: string; centers: number }[] }

export async function picture(map: SVGSVGElement, end: Ending): Promise<File> {
    const board = await drawn(map);
    const canvas = document.createElement('canvas');
    canvas.width = WIDE;
    canvas.height = HEAD + board.height + FOOT;
    const c = canvas.getContext('2d')!;
    const style = getComputedStyle(document.documentElement);
    const color = (name: string) => style.getPropertyValue(`--${name}`).trim();
    const fill = (what: string, x: number, y: number, w: number, h: number) => { c.fillStyle = what; c.fillRect(x, y, w, h); };
    const mark = (power: string, x: number, y: number, size: number) => {
        c.save();
        c.translate(x, y);
        c.scale(size / 16, size / 16);
        fill('#fff', -0.7, -0.7, 17.4, 17.4);
        fill(color(power), 0, 0, 16, 16);
        c.fillStyle = '#fff';
        c.fill(new Path2D(emblems[power]));
        c.restore();
    };
    await Promise.all([document.fonts.load('600 64px Besley'), document.fonts.load('600 28px "Libre Franklin"')]);

    fill(color('sea'), 0, 0, WIDE, canvas.height);
    fill(end.victors.length === 1 ? color(end.victors[0]) : color('deep'), 0, 0, WIDE, HEAD);
    end.victors.forEach((p, i, all) => { if (all.length > 1) fill(color(p), (WIDE * i) / all.length, HEAD - 14, WIDE / all.length + 1, 14); });
    end.victors.forEach((p, i) => mark(p, 60 + i * 60, 34, 48));
    c.fillStyle = '#fff';
    c.font = `600 62px ${color('display')}`;
    c.fillText(end.title, 60, 166, WIDE - 420);
    c.font = `500 27px ${color('text')}`;
    c.fillText(end.note, 60, 208, WIDE - 420);
    c.textAlign = 'right';
    c.font = `600 38px ${color('display')}`;
    c.fillText('Seven Fronts', WIDE - 60, 76);

    c.drawImage(board, 0, HEAD);
    const grain = new Image();
    grain.src = getComputedStyle(map.closest('.map')!.querySelector('.grain')!).backgroundImage.slice(5, -2).replace(/\\"/g, '"');
    await grain.decode();
    c.save();
    c.globalAlpha = 0.16;
    c.globalCompositeOperation = 'multiply';
    c.fillStyle = c.createPattern(grain, 'repeat')!;
    c.fillRect(0, HEAD, WIDE, board.height);
    c.restore();

    fill(color('paper'), 0, HEAD + board.height, WIDE, FOOT);
    c.textAlign = 'left';
    end.standings.forEach((s, i) => {
        const [x, y] = [60 + i * ((WIDE - 120) / 7), HEAD + board.height + 34];
        if (end.victors.includes(s.power)) fill(color('marked'), x - 14, HEAD + board.height, 205, FOOT);
        mark(s.power, x, y, 46);
        c.fillStyle = color('ink');
        c.font = `700 36px ${color('text')}`;
        c.fillText(`${s.centers}`, x + 58, y + 36);
        c.font = `600 21px ${color('text')}`;
        c.fillText(s.name, x, y + 80, 180);
        c.font = `500 21px ${color('text')}`;
        c.fillText(s.player, x, y + 110, 180);
    });
    const blob = await new Promise<Blob>((done, fail) => { canvas.toBlob((b) => (b ? done(b) : fail(new Error('no picture'))), 'image/png'); });
    return new File([blob], 'seven-fronts.png', { type: 'image/png' });
}

/** Phones offer to send it on. Everything else saves it. */
export async function handOver(file: File) {
    if (window.matchMedia('(pointer: coarse)').matches && navigator.canShare?.({ files: [file] })) {
        try { await navigator.share({ files: [file] }); return; } catch (e) { if ((e as Error).name === 'AbortError') return; }
    }
    const link = Object.assign(document.createElement('a'), { href: URL.createObjectURL(file), download: file.name });
    link.click();
    setTimeout(() => URL.revokeObjectURL(link.href), 1000);
}
