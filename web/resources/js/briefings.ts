// What a player should know about the power they were dealt. Short on purpose: one fact, one danger, one way to begin.
export interface Briefing { reach: string; danger: string; opening: string; talk: string }
export const briefings: Record<string, Briefing> = {
    US: {
        reach: 'Central America is yours for the taking. Brazil and Formosa are contested, by France and by Japan.',
        danger: 'You are the hardest power to attack, and the slowest to matter. Your fleet in the Philippines is on its own, two moves from Japan.',
        opening: 'New York to the Caribbean Sea in spring. In autumn it carries the army from the Gulf States to Brazil.',
        talk: 'Japan, about Formosa. France, about Brazil.',
    },
    SU: {
        reach: 'Poland and Denmark in the west, Central Asia in the middle.',
        danger: 'You can be hit from both ends at once: Leningrad by Germany and Vladivostok by Japan. Moscow can help only one of them.',
        opening: 'Moscow through the Volga to Central Asia takes a sure center in autumn, but leaves the west thin. Moscow toward Poland does the reverse.',
        talk: 'Germany and Japan, before the first turn. You need peace with at least one of them.',
    },
    JP: {
        reach: 'The Yangtze Delta is yours in the first year. Formosa is a race with the United States.',
        danger: 'Your corner is poor. After the first two centers every further one belongs to someone, so you need to choose an enemy early.',
        opening: 'Manchuria through North China to the Yangtze Delta, and Tokyo to the Philippine Sea. In autumn it carries the army from Kyushu to Formosa.',
        talk: 'The Soviet Union, about Vladivostok, and Britain, about China.',
    },
    IT: {
        reach: 'Bavaria, the Balkans and the Rhineland, all wanted by others too.',
        danger: 'Germany can attack Milan with two units in the first year.',
        opening: 'Milan to the Balkans, Rome to the Central Mediterranean, and Tripoli to Tunisia, next to Algiers. Algiers is weak if France looks north.',
        talk: 'Germany, about the line between you. France, about Africa.',
    },
    DE: {
        reach: 'Six neutral centers: the Low Countries, Bavaria, Denmark, Poland, the Balkans and the Rhineland. All of them have other takers.',
        danger: 'You have the most neighbors, and Berlin can be attacked by the Soviet Union in the first year.',
        opening: 'Take what nobody else can reach in force, and do not try for all six. Two units on one center beat two units on two.',
        talk: 'Everyone, but first the Soviet Union and France. Fighting both is how Germany falls.',
    },
    GB: {
        reach: 'Bombay is close to Bengal. In Europe, the Low Countries and Denmark.',
        danger: 'Bengal is far from home and gets no help except from what you build there.',
        opening: 'London to the North Sea in spring. In autumn it carries the army from Clydeside to Denmark or the Low Countries.',
        talk: 'France and Germany, and side with one of them. Japan, about the border in the east.',
    },
    FR: {
        reach: 'The Low Countries, the Rhineland, Bavaria, and Brazil across the sea.',
        danger: 'You start with four centers, so others look at you first. Italy can attack Algiers with two units in the first year.',
        opening: 'Paris to the Low Countries or the Rhineland, and Morocco to the Middle Atlantic, on the way to Brazil.',
        talk: 'Italy, about Algiers, and Britain, about the Low Countries.',
    },
};
