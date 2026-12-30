// What a player should know about the power they were dealt. Short on purpose: one fact, one danger, one way to begin.
export interface Briefing { reach: string; danger: string; opening: string; talk: string }
export const briefings: Record<string, Briefing> = {
    US: {
        reach: 'Central America is yours for the taking. Formosa is a race with Japan. West Africa and Morocco are three moves away, and France and Italy want them too.',
        danger: 'The Philippines are your only port in Asia, and help from New York is too far away. If your fleet leaves for Formosa, Japan can walk in from the Philippine Sea.',
        opening: 'The Gulf States to Central America. New York to the Northwest Atlantic, and in autumn to the Middle Atlantic, next to West Africa and Morocco.',
        talk: 'Japan, about Formosa and the Philippines. France, about Morocco and West Africa.',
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
        reach: 'Bavaria, the Balkans and the Rhineland, all wanted by others too, and Morocco by sea.',
        danger: 'Germany can attack Milan with two units in the first year, and once your army has left it, France can walk in through Provence. If your fleet leaves Rome, France can walk in from the Western Mediterranean.',
        opening: 'Milan to the Balkans. Tripoli to Tunisia, and Rome to the Western Mediterranean, where it keeps the French fleet out. In autumn it can carry the army from Tunisia to Morocco.',
        talk: 'Germany, about the line between you. France, about Milan, Africa and the sea between you.',
    },
    DE: {
        reach: 'Six neutral centers: the Low Countries, Bavaria, Denmark, Poland, the Balkans and the Rhineland. All of them have other takers.',
        danger: 'You have the most neighbors. If your fleet leaves Hamburg, Britain can walk in from the North Sea, and the Soviet Union can attack Berlin with two units.',
        opening: 'Take what nobody else can reach in force, and do not try for all six. Two units on one center beat two units on two. France cannot cross the Maginot Line, so its army has to come through the Low Countries.',
        talk: 'Everyone, but first the Soviet Union and Britain. Fighting both is how Germany falls.',
    },
    GB: {
        reach: 'Bombay is close to Bengal. In Europe, the Low Countries and Denmark.',
        danger: 'When your fleet leaves London and not for the North Sea, Germany can walk in from there. Bengal is far from home and gets no help except from what you build there.',
        opening: 'London to the North Sea in spring. In autumn it carries the army from Clydeside to Denmark or the Low Countries. An army that sails cannot guard London.',
        talk: 'France and Germany, about the Low Countries, and side with one of the two. Japan, about the border in the east.',
    },
    FR: {
        reach: 'The Low Countries and Morocco are one move away. West Africa and the Rhineland come after them.',
        danger: 'Your only fleet is in Algiers. If it leaves, Italy can walk in from the Western Mediterranean, and if your armies leave, Britain can walk into Bordeaux or Paris through the English Channel.',
        opening: 'Paris to the Low Countries, or Bordeaux to Provence, next to Milan, but not both before you know what Britain wants. Algiers to Morocco takes a sure center and leaves Algiers open, so settle that with Italy first.',
        talk: 'Italy, about Algiers, and Britain, about the English Channel and the Low Countries.',
    },
};
