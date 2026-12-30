// What the server says about one game.
export interface Seat { id: number; power: string | null; player: string | null; computer: boolean; mine: boolean; open: boolean; alive: boolean; rating: number | null; ratingChange: number | null }
export interface Game {
    id: number; name: string; status: 'lobby' | 'active' | 'won' | 'drawn' | 'ended'; orderHours: number; adjustHours: number; winner: string | null; sharers: string[] | null; anonymous: boolean; reliable: boolean; grace: boolean; reveal: boolean; rated: boolean; press: 'all' | 'public' | 'none'; inviteUrl: string | null;
    lastYear: number | 'drawn' | null; computers: boolean; practice: boolean; isHost: boolean; rematch: { id: number; status: string; seats_count: number } | null;
}

/** When a game with a last year ends, in words (11.3). */
export const endsAfter = ({ lastYear }: Game) => (lastYear === 'drawn' ? '1945, 1946 or 1947 (drawn at random, and kept secret)' : String(lastYear));
