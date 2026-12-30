// What a player should know about the power they were dealt. Short on purpose: one fact, one danger, one way to begin.
export interface Briefing { reach: string; danger: string; opening: string; talk: string }
export const briefings: Record<string, Briefing> = {
    US: {
        reach: 'Central America is yours for the taking. Formosa is a race with Japan. West Africa is three moves away, and France, Italy and Britain want it too.',
        danger: 'The Philippines are your only port in Asia, and help from New York is too far away. If your fleet leaves for Formosa, Japan can walk in from the Philippine Sea.',
        opening: 'The Gulf States to Central America. New York to the Caribbean Sea, and in autumn to the Middle Atlantic, next to West Africa.',
        talk: 'Japan, about Formosa and the Philippines. France, about West Africa.',
    },
    SU: {
        reach: 'Poland and Denmark in the west, Central Asia in the middle.',
        danger: 'You can be hit from both ends at once. Germany reaches Leningrad through Poland or the Baltic Sea, and Japan reaches Vladivostok through Korea or the Sea of Japan. Moscow can help only one of them.',
        opening: 'Moscow through the Volga to Central Asia takes a sure center in autumn, but leaves the west thin. Moscow toward Poland does the reverse. Let Vladivostok hold until you know what Japan wants.',
        talk: 'Germany and Japan, before the first turn. You need peace with at least one of them.',
    },
    JP: {
        reach: 'The Yangtze Delta is yours in the first year. Formosa is a race with the United States.',
        danger: 'When your army leaves Manchuria, the Soviet Union can walk in from Vladivostok through Korea. After the first two centers every further one belongs to someone, so choose an enemy early.',
        opening: 'Manchuria through North China to the Yangtze Delta, and Tokyo to the Philippine Sea. In autumn it carries the army from Kyushu to Formosa.',
        talk: 'The Soviet Union, about Vladivostok and Manchuria, and Britain, about China.',
    },
    IT: {
        reach: 'Bavaria, the Balkans and the Rhineland, all wanted by others too, and West Africa behind Algiers.',
        danger: 'Germany can attack Milan with two units in the first year. If your fleet leaves Rome, France can walk in from the Western Mediterranean.',
        opening: 'Milan to the Balkans, and Tripoli to Tunisia, next to Algiers. Rome to the Western Mediterranean keeps the French fleets out of it.',
        talk: 'Germany, about the line between you. France, about Africa and the sea between you.',
    },
    DE: {
        reach: 'Six neutral centers: the Low Countries, Bavaria, Denmark, Poland, the Balkans and the Rhineland. All of them have other takers.',
        danger: 'You have the most neighbors. If your fleet leaves Hamburg, Britain can walk in from the North Sea, and the Soviet Union can attack Berlin with two units.',
        opening: 'Take what nobody else can reach in force, and do not try for all six. Two units on one center beat two units on two. France cannot cross the Maginot Line, so its army has to come through the Low Countries.',
        talk: 'Everyone, but first the Soviet Union and Britain. Fighting both is how Germany falls.',
    },
    GB: {
        reach: 'Bombay is close to Bengal. In Europe, the Low Countries and Denmark.',
        danger: 'When your fleet leaves London, France can walk in through the English Channel. Bengal is far from home and gets no help except from what you build there.',
        opening: 'London to the North Sea in spring. In autumn it carries the army from Clydeside to Denmark or the Low Countries. Before that, get a promise from France to stay out of the English Channel, or let the army guard London.',
        talk: 'France, about the English Channel, before anything else. Germany, and side with one of the two. Japan, about the border in the east.',
    },
    FR: {
        reach: 'The Low Countries, West Africa next to Morocco, and later the Rhineland.',
        danger: 'You start with four centers, so others look at you first. Italy can attack Algiers with two units in the first year, and Britain can walk into Bordeaux or Paris through the English Channel.',
        opening: 'Paris to the Low Countries, and Morocco to West Africa. Let Algiers hold until you know what Italy wants.',
        talk: 'Italy, about Algiers, and Britain, about the English Channel and the Low Countries.',
    },
};
