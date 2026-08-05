import assert from 'node:assert/strict';
import { splitStoryScriptText } from '../../resources/js/user/lib/story-script-segmentation.mjs';

const withManualBreaks = `One morning, Mommy Rabbit was going out. She said to Bunny,
"Don't open the door for strangers." Bunny nodded.
Soon, knock, knock! Bunny listened carefully.`;
const continuous = 'One morning, Mommy Rabbit was going out. She said to Bunny, "Don\'t open the door for strangers." Bunny nodded. Soon, knock, knock! Bunny listened carefully.';

assert.deepEqual(splitStoryScriptText(withManualBreaks), splitStoryScriptText(continuous));
assert.equal(splitStoryScriptText(continuous).length, 5);
assert.deepEqual(
  splitStoryScriptText('小兔认真听。门外又响了！它没有开门。兔妈妈回来了。'),
  ['小兔认真听。', '门外又响了！', '它没有开门。', '兔妈妈回来了。'],
);

console.log('story script segmentation tests passed');
