// What the server says about one game.
export interface Seat { id: number; power: string | null; player: string | null; computer: boolean; mine: boolean; open: boolean; alive: boolean; rating: number | null; ratingChange: number | null }
export interface Game {
    id: number; name: string; status: 'lobby' | 'active' | 'won' | 'drawn' | 'ended'; orderHours: number; adjustHours: number; winner: string | null; sharers: string[] | null; anonymous: boolean; reliable: boolean; grace: boolean; reveal: boolean; rated: boolean; press: 'all' | 'public' | 'none'; inviteUrl: string | null;
    weekendsOff: boolean; timeZone: string; lastYear: number | 'drawn' | null; computers: boolean; practice: boolean; isHost: boolean; rematch: { id: number; status: string; seats_count: number } | null;
}

/** What this board would do to the player's rating (14.4): if the rules ended the game on it, with a draw that everyone voted for, and with 18 centers. */
export interface Outlook { last: number; draw: number; win: number }

/** How a game with a last year ends, in words (11.3). */
export const lastYearRule = ({ lastYear }: Game) => (!lastYear ? '' : lastYear === 'drawn'
    ? 'From 1945 on, every autumn has a one in three chance to be the last, and 1950 is the last at the latest. Then whoever has the most centers comes first.'
    : `The game ends after ${lastYear} at the latest, and then whoever has the most centers comes first.`);
